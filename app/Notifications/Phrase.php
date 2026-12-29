<?php

namespace App\Notifications;

use App\Models\Event;
use BackedEnum;
use Closure;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Stringable;

/**
 * Texte d'une alerte, gardé avec ses valeurs : chacun le lit dans sa langue, même s'il en change plus tard.
 * Converti en chaîne, il donne le français.
 */
final class Phrase implements Stringable
{
    /** @param array<string, mixed> $values textes, nombres, dates, Phrase, ou liste de ceux-ci */
    private function __construct(private string $key, private array $values) {}

    /** @param array<string, mixed> $values */
    public static function of(string $key, array $values = []): self
    {
        return new self($key, $values);
    }

    /** Le libellé d'une valeur ; le texte français est aussi la clé de traduction. */
    public static function label(BackedEnum $value): self
    {
        return new self(self::french(fn (): string => $value->label()), []);
    }

    /** Pour ce qui est gardé en base ou dans le journal : le français, quelle que soit la langue de la page. */
    public static function french(Closure $text): string
    {
        $locale = app()->getLocale();
        app()->setLocale('fr');

        try {
            return $text();
        } finally {
            app()->setLocale($locale);
        }
    }

    public function __toString(): string
    {
        return self::french(fn (): string => self::render($this->toArray()));
    }

    /** Dans la langue en cours. */
    public function translated(): string
    {
        return self::render($this->toArray());
    }

    /** @return array{key: string, values: array<string, mixed>} */
    public function toArray(): array
    {
        return ['key' => $this->key, 'values' => array_map(self::store(...), $this->values)];
    }

    /** Une alerte enregistrée, dans la langue de la page. @param array<string, mixed> $data */
    public static function show(array $data, string $field): string
    {
        return match (true) {
            isset($data['phrases'][$field]) => self::render($data['phrases'][$field]),
            // Une annonce reste telle que la fédération l'a écrite.
            isset($data['announcement_id']) => (string) $data[$field],
            default => (string) __($data[$field]),
        };
    }

    private static function store(mixed $value): mixed
    {
        return match (true) {
            $value instanceof self => $value->toArray(),
            $value instanceof DateTimeInterface => ['date' => $value->format('Y-m-d')],
            // Deux dates : la durée d'un événement.
            is_array($value) && ($value[0] ?? null) instanceof DateTimeInterface => ['period' => array_map(fn (DateTimeInterface $date): string => $date->format('Y-m-d'), $value)],
            is_array($value) => ['list' => array_map(self::store(...), array_values($value))],
            default => $value,
        };
    }

    private static function render(mixed $value): string
    {
        return match (true) {
            ! is_array($value) => (string) $value,
            isset($value['date']) => Carbon::parse($value['date'])->locale(app()->getLocale())->isoFormat(__('dddd D MMMM')),
            isset($value['period']) => Event::period(Carbon::parse($value['period'][0])->locale(app()->getLocale()), Carbon::parse($value['period'][1])->locale(app()->getLocale())),
            isset($value['list']) => implode(', ', array_map(self::render(...), $value['list'])),
            default => __($value['key'], array_map(self::render(...), $value['values'])),
        };
    }
}
