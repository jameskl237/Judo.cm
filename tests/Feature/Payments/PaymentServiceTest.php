<?php

namespace Tests\Feature\Payments;

use App\Contracts\PaymentGateway;
use App\Enums\LicenceStatus;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Models\Athlete;
use App\Models\AuditLog;
use App\Models\Fee;
use App\Models\Licence;
use App\Models\Payment;
use App\Models\User;
use App\Services\Federation\LicenceService;
use App\Services\Payments\PaymentService;
use App\Services\Payments\SimulatedGateway;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class PaymentServiceTest extends TestCase
{
    use RefreshDatabase;

    private const INPUT = ['operator' => 'mtn', 'phone' => '6 70 12 34 56'];

    private User $agent;

    private Licence $licence;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ReferenceDataSeeder::class);
        Fee::where('type', 'athlete_licence')->update(['amount' => 5000, 'active' => true]);
        $this->agent = User::factory()->role(Role::FederationAgent)->create();
        $this->licence = $this->newLicence();
    }

    private function newLicence(): Licence
    {
        return app(LicenceService::class)->request($this->agent, ['function' => 'athlete', 'athlete_id' => Athlete::factory()->create()->id]);
    }

    private function pay(?Licence $licence = null, ?string $key = null, array $input = self::INPUT): Payment
    {
        return app(LicenceService::class)->pay($this->agent, $licence ?? $this->licence, $input, $key);
    }

    private function answer(Payment $payment, bool $succeeded = true, ?int $amount = null): void
    {
        app(PaymentService::class)->handleCallback((new SimulatedGateway)->callback($payment, $succeeded, $amount));
    }

    private function assertInvalid(string $key, callable $action): void
    {
        try {
            $action();
            $this->fail("Une erreur sur $key était attendue");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());
        }
    }

    public function test_only_the_callback_confirms_and_the_phone_is_never_stored(): void
    {
        $payment = $this->pay();
        $this->assertSame([PaymentStatus::Pending, 5000, 'licence'], [$payment->status, $payment->amount, $payment->payable_type]);
        $this->assertSame(LicenceStatus::Requested, $this->licence->refresh()->status);
        $this->assertStringNotContainsString('70123456', json_encode([DB::table('payments')->get(), DB::table('audit_logs')->get()]));

        $this->answer($payment);
        $this->assertSame(LicenceStatus::Paid, $this->licence->refresh()->status);
        $payment->refresh();
        $this->assertSame([PaymentStatus::Confirmed, today()->year.'-000001'], [$payment->status, $payment->receipt_number]);
        $this->assertInvalid('payment', fn () => $this->pay());
    }

    public function test_a_repeated_callback_changes_nothing(): void
    {
        $payment = $this->pay();
        $this->answer($payment);
        $before = [$payment->fresh()->toArray(), AuditLog::count()];
        $this->answer($payment);
        $this->answer($payment, succeeded: false);
        $this->assertSame($before, [$payment->fresh()->toArray(), AuditLog::count()]);
    }

    public function test_a_wrong_amount_is_logged_and_not_accepted(): void
    {
        $payment = $this->pay();
        $this->answer($payment, amount: 50);
        $this->assertSame(PaymentStatus::Pending, $payment->refresh()->status);
        $this->assertTrue(AuditLog::where('action', 'paiement.montant_different')->exists());
    }

    public function test_a_failed_payment_can_be_tried_again_but_a_running_one_cannot(): void
    {
        $first = $this->pay();
        $this->assertInvalid('payment', fn () => $this->pay());
        $this->answer($first, succeeded: false);
        $second = $this->pay();
        $this->assertTrue($this->licence->fresh()->payment->is($second));

        // Sans réponse après 15 minutes, un nouvel essai est permis ; deux confirmations se voient au journal.
        $this->travel(16)->minutes();
        $third = $this->pay();
        $this->answer($second);
        $this->answer($third);
        $this->assertSame(LicenceStatus::Paid, $this->licence->refresh()->status);
        $this->assertSame(2, Payment::whereNotNull('receipt_number')->distinct()->count('receipt_number'));
        $this->assertSame(1, AuditLog::where('action', 'licence.paiement_en_double')->count());
    }

    public function test_the_idempotency_key_returns_the_same_payment(): void
    {
        $this->assertTrue($this->pay(key: 'abc')->is($this->pay(key: 'abc')));
        $this->assertDatabaseCount('payments', 1);
        $this->assertInvalid('idempotency_key', fn () => $this->pay($this->newLicence(), 'abc'));
    }

    public function test_input_is_checked(): void
    {
        $this->assertInvalid('phone', fn () => $this->pay(input: ['operator' => 'mtn', 'phone' => '123']));
        $this->assertInvalid('phone', fn () => $this->pay(input: ['operator' => 'mtn', 'phone' => ['x']]));
        $this->assertInvalid('operator', fn () => $this->pay(input: ['operator' => 'visa', 'phone' => '670123456']));
    }

    public function test_an_unreachable_provider_marks_the_payment_as_failed(): void
    {
        $this->mock(PaymentGateway::class, function (MockInterface $mock) {
            $mock->shouldReceive('name')->andReturn('test');
            $mock->shouldReceive('start')->andThrow(new RuntimeException('réseau'));
        });
        $this->assertInvalid('payment', fn () => $this->pay());
        $this->assertSame(PaymentStatus::Failed, Payment::sole()->status);
    }

    public function test_the_simulation_is_refused_in_production(): void
    {
        $this->app['env'] = 'production';
        $this->withToken($this->agent->createToken('t')->plainTextToken)->getJson('/api/v1/licences')->assertOk();
        $this->postJson("/api/v1/licences/{$this->licence->id}/payment", self::INPUT)->assertStatus(503);
        $this->assertDatabaseEmpty('payments');
    }

    public function test_the_webhook_checks_the_signature(): void
    {
        $payment = $this->pay();
        $request = (new SimulatedGateway)->callback($payment, true);
        $send = fn (string $body, string $signature) => $this->call('POST', '/api/v1/payments/webhook', server: ['HTTP_X_SIGNATURE' => $signature, 'HTTP_ACCEPT' => 'application/json'], content: $body);
        $signature = $request->headers->get('X-Signature');

        $send($request->getContent(), '')->assertForbidden();
        $send($request->getContent().' ', $signature)->assertForbidden();
        $this->assertSame(PaymentStatus::Pending, $payment->refresh()->status);
        $send($request->getContent(), $signature)->assertNoContent();
        $this->assertSame(PaymentStatus::Confirmed, $payment->refresh()->status);
    }

    public function test_the_receipt_needs_a_signed_link(): void
    {
        $this->travelTo('2026-12-28 23:30');
        $payment = $this->pay();
        $this->assertNull($payment->receipt_url);
        $this->answer($payment);
        $payment->refresh();
        $this->withoutVite()->get($payment->receipt_url)->assertOk()->assertSee($payment->receipt_number)->assertSee('5 000 FCFA')->assertSee('29/12/2026 00:30');
        $this->get("/recus/{$payment->id}")->assertForbidden();
        $url = $payment->receipt_url;
        $this->travel(31)->minutes();
        $this->get($url)->assertForbidden();
    }
}
