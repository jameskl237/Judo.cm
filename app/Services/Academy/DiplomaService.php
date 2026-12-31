<?php

namespace App\Services\Academy;

use App\Models\Athlete;
use App\Models\Candidate;
use App\Models\Diploma;
use App\Models\ExamGrade;
use App\Models\User;
use App\Services\Identity\AuditLogger;
use App\Services\Identity\QrCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;

/** Diplômes de DAN et grade de l'athlète (ACA-09) : ils suivent la publication des admis (ExamResultService). */
class DiplomaService
{
    public function __construct(private AuditLogger $audit) {}

    /** Dans la transaction de la publication. @param Collection<int, Candidate> $admitted */
    public function award(User $actor, ExamGrade $exam, Collection $admitted): void
    {
        foreach ($admitted as $candidate) {
            $athlete = Athlete::with('grade')->lockForUpdate()->findOrFail($candidate->entry->athlete_id);
            $diploma = Diploma::where('candidate_id', $candidate->id)->first()
                ?? (new Diploma)->forceFill(['candidate_id' => $candidate->id, 'grade_id' => $exam->grade_id, 'number' => $this->nextNumber($exam->event->starts_on->year)]);
            $diploma->forceFill(['previous_grade_id' => $athlete->grade_id, 'revoked_at' => null])->save();
            $this->audit->record('passage.diplome', $actor, $athlete, ['numero' => $diploma->number]);

            // Un grade plus haut, saisi entre-temps, reste.
            if ($athlete->grade->position < $exam->grade->position) {
                $this->setGrade($actor, $athlete, $exam->grade_id);
            }
        }
    }

    /** La liste est retirée pour correction : diplômes suspendus, grades rendus. */
    public function revoke(User $actor, ExamGrade $exam): void
    {
        foreach (Diploma::with('candidate.entry')->whereNull('revoked_at')->whereIn('candidate_id', $exam->candidates()->select('id'))->get() as $diploma) {
            $diploma->forceFill(['revoked_at' => now()])->save();
            $athlete = Athlete::lockForUpdate()->findOrFail($diploma->candidate->entry->athlete_id);
            $this->audit->record('passage.diplome_retire', $actor, $athlete, ['numero' => $diploma->number]);

            if ($athlete->grade_id === $diploma->grade_id && $diploma->previous_grade_id !== $diploma->grade_id) {
                $this->setGrade($actor, $athlete, $diploma->previous_grade_id);
            }
        }
    }

    /** Les diplômes valables que ce compte peut ouvrir : ceux des dossiers qu'il voit. @return Builder<Diploma> */
    public function visibleTo(User $actor): Builder
    {
        return $this->query()->whereNull('revoked_at')->whereIn('candidate_id', app(CandidateService::class)->visibleTo($actor)->select('candidates.id'));
    }

    public function qrCode(Diploma $diploma): string
    {
        return QrCode::svg($this->verificationUrl($diploma));
    }

    /** Adresse du QR code. La signature couvre le chemin seul : elle ne dépend pas du domaine. */
    public function verificationUrl(Diploma $diploma): string
    {
        return url(URL::signedRoute('diplomas.verify', ['diploma' => $diploma->id], absolute: false));
    }

    /** Null si l'adresse a été fabriquée ou modifiée. Un diplôme retiré se lit en base. */
    public function verify(Request $request, string $id): ?Diploma
    {
        return $request->hasValidSignature(absolute: false) ? $this->query()->find($id) : null;
    }

    /** @return Builder<Diploma> */
    private function query(): Builder
    {
        return Diploma::with(['grade', 'candidate.entry.athlete', 'candidate.entry.club.region', 'candidate.entry.event']);
    }

    private function setGrade(User $actor, Athlete $athlete, string $gradeId): void
    {
        $before = $athlete->grade_id;
        $athlete->forceFill(['grade_id' => $gradeId])->save();
        $this->audit->record('athlete.grade', $actor, $athlete, ['avant' => $before, 'apres' => $gradeId]);
    }

    private function nextNumber(int $year): string
    {
        $prefix = "DAN-{$year}-";
        $last = Diploma::where('number', 'like', $prefix.'%')->lockForUpdate()->max('number');

        return $prefix.str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 5, '0', STR_PAD_LEFT);
    }
}
