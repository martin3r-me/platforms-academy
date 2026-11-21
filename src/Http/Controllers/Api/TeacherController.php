<?php

namespace Platform\Academy\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Platform\Academy\Models\AcademyLesson;
use Platform\Academy\Models\AcademyLessonTakeaway;
use Platform\Core\Http\Controllers\ApiController;

/**
 * Lehrer-Schnittstelle: Lektionen in Merksätze übersetzen (Entwürfe). Freigeben kann nur ein anderer
 * Mensch in der Oberfläche — der Lehrer entwirft, die Organisation entscheidet.
 */
class TeacherController extends ApiController
{
    /**
     * GET /api/academy/teacher/pending
     * Veröffentlichte Lektionen des Teams, deren aktueller Stand noch keine Merksätze hat (nie entworfen
     * oder Inhalt seitdem geändert). Höchstens 5, mit Inhalt.
     */
    public function pending(Request $request)
    {
        $teamId = $this->teamId();
        if (! $teamId) {
            return $this->error('Kein Team im Token-Kontext.', null, 422);
        }
        $out = [];
        AcademyLesson::query()
            ->where('team_id', $teamId)
            ->where('status', AcademyLesson::STATUS_PUBLISHED)
            ->with('takeaways')
            ->orderBy('updated_at')
            ->chunk(100, function ($lessons) use (&$out) {
                foreach ($lessons as $lesson) {
                    $hash = AcademyLessonTakeaway::hashOf($lesson);
                    if ($lesson->takeaways->contains(fn ($t) => $t->lesson_hash === $hash && $t->status !== AcademyLessonTakeaway::STATUS_RETIRED)) {
                        continue;
                    }
                    $out[] = [
                        'uuid' => $lesson->uuid,
                        'title' => $lesson->title,
                        'summary' => $lesson->summary,
                        'content' => (string) $lesson->content,
                        'has_approved' => $lesson->takeaways->contains('status', AcademyLessonTakeaway::STATUS_APPROVED),
                    ];
                    if (count($out) >= 5) {
                        return false;
                    }
                }
            });

        return $this->success($out, 'Offene Lektionen');
    }

    /**
     * POST /api/academy/teacher/lessons/{uuid}/takeaways  { takeaways: [{kind, trigger?, text, why?}] }
     * Entwürfe für den aktuellen Stand der Lektion — ersetzt offene Entwürfe; Freigegebenes bleibt, bis
     * die neuen freigegeben sind.
     */
    public function draft(Request $request, string $uuid)
    {
        $teamId = $this->teamId();
        $lesson = $teamId ? AcademyLesson::query()->where('team_id', $teamId)->where('uuid', $uuid)->first() : null;
        if (! $lesson) {
            return $this->notFound('Lektion nicht gefunden.');
        }
        $data = $request->validate([
            'takeaways' => 'required|array|min:1|max:20',
            'takeaways.*.kind' => 'required|string|in:' . implode(',', AcademyLessonTakeaway::KINDS),
            'takeaways.*.trigger' => 'nullable|string|max:500',
            'takeaways.*.text' => 'required|string|max:2000',
            'takeaways.*.why' => 'nullable|string|max:2000',
        ]);
        $hash = AcademyLessonTakeaway::hashOf($lesson);
        $userId = (int) Auth::id();
        DB::transaction(function () use ($lesson, $data, $hash, $userId) {
            $lesson->takeaways()->where('status', AcademyLessonTakeaway::STATUS_DRAFT)->delete();
            foreach (array_values($data['takeaways']) as $i => $t) {
                $lesson->takeaways()->create([
                    'team_id' => $lesson->team_id,
                    'kind' => $t['kind'],
                    'trigger' => trim((string) ($t['trigger'] ?? '')) ?: null,
                    'text' => trim($t['text']),
                    'why' => trim((string) ($t['why'] ?? '')) ?: null,
                    'status' => AcademyLessonTakeaway::STATUS_DRAFT,
                    'lesson_hash' => $hash,
                    'drafted_by_user_id' => $userId,
                    'sort_order' => $i,
                ]);
            }
        });

        return $this->success(['uuid' => $lesson->uuid, 'drafts' => count($data['takeaways'])], 'Merksätze entworfen — warten auf Freigabe');
    }

    protected function teamId(): ?int
    {
        $user = Auth::user();

        return $user?->current_team_id ? (int) $user->current_team_id : null;
    }
}
