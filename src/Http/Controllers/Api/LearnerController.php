<?php

namespace Platform\Academy\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Platform\Academy\Models\AcademyLesson;
use Platform\Academy\Models\AcademyPath;
use Platform\Academy\Models\AcademyUserAssignment;
use Platform\Academy\Services\AcademyProgressService;
use Platform\Academy\Services\AcademyQuizService;
use Platform\Core\Http\Controllers\ApiController;

/**
 * Lernende-Schnittstelle — derselbe Weg für jeden Token-User, Mensch wie Agent.
 *
 * Was mir zugewiesen ist, den Kurs lesen (Markdown, Quiz ohne Lösungen), eine Lektion abschließen
 * oder das Quiz abgeben. Abschluss, Einschreibung, Pflicht-Status und Zertifikat laufen über
 * dieselben Services wie in der Oberfläche — ein Engram lernt nicht an der Academy vorbei.
 *
 * Team = current_team_id des Token-Users; nur veröffentlichte Kurse/Lektionen dieses Teams.
 */
class LearnerController extends ApiController
{
    /**
     * GET /api/academy/learner/assignments
     * Offene und erledigte Zuweisungen (Pflicht zuerst, dann nach Fälligkeit).
     */
    public function assignments(Request $request)
    {
        $user = Auth::user();
        $teamId = $this->teamId();
        if (! $teamId) {
            return $this->error('Kein Team im Token-Kontext.', null, 422);
        }

        $items = AcademyUserAssignment::query()
            ->where('user_id', $user->id)
            ->where('team_id', $teamId)
            ->where('status', '!=', AcademyUserAssignment::STATUS_REVOKED)
            ->with('path')
            ->get()
            ->filter(fn (AcademyUserAssignment $ua) => $ua->path !== null)
            ->map(function (AcademyUserAssignment $ua) use ($user) {
                $progress = $ua->path->progressFor($user->id);

                return [
                    'path_uuid' => $ua->path->uuid,
                    'title' => $ua->path->title,
                    'is_mandatory' => (bool) $ua->is_mandatory,
                    'status' => $ua->status,
                    'is_completed' => $ua->isCompleted(),
                    'is_overdue' => $ua->status === AcademyUserAssignment::STATUS_OVERDUE,
                    'due_at' => $ua->due_at?->toDateString(),
                    'completed_at' => $ua->completed_at?->toIso8601String(),
                    'lessons_total' => (int) ($progress['total'] ?? 0),
                    'lessons_completed' => (int) ($progress['completed'] ?? 0),
                    'updated_at' => $ua->path->updated_at?->toIso8601String(),
                ];
            })
            ->sortBy(fn ($i) => [$i['is_completed'] ? 1 : 0, $i['is_mandatory'] ? 0 : 1, $i['due_at'] ?? '9999-99-99'])
            ->values()
            ->all();

        return $this->success($items, 'Zuweisungen geladen');
    }

    /**
     * GET /api/academy/learner/courses/{uuid}
     * Ein Kurs mit seinen veröffentlichten Lektionen: Inhalt als Markdown, eigener Stand, Quiz-Fragen
     * mit Antwort-Optionen — ohne die richtigen Antworten.
     */
    public function course(Request $request, string $uuid)
    {
        $user = Auth::user();
        $path = $this->path($uuid);
        if (! $path) {
            return $this->notFound('Kurs nicht gefunden.');
        }
        $done = array_flip(app(AcademyProgressService::class)->completedLessonIdsForUser(
            $user->id, $path->publishedLessons()->pluck('academy_lessons.id')->all()
        ));

        $lessons = $path->publishedLessons()->with(['quiz.questions.options', 'takeaways'])->get()
            ->map(fn (AcademyLesson $lesson) => [
                'uuid' => $lesson->uuid,
                'title' => $lesson->title,
                'summary' => $lesson->summary,
                'content' => (string) $lesson->content,
                'estimated_minutes' => $lesson->estimated_minutes,
                'sort_order' => $lesson->pivot->sort_order ?? $lesson->sort_order,
                'updated_at' => $lesson->updated_at?->toIso8601String(),
                'completed' => isset($done[$lesson->id]),
                // Freigegebene Merksätze: was die Lektion fürs Handeln heißt — Lernende übernehmen sie direkt.
                'takeaways' => $lesson->takeaways->where('status', \Platform\Academy\Models\AcademyLessonTakeaway::STATUS_APPROVED)
                    ->map(fn ($t) => ['id' => $t->id, 'kind' => $t->kind, 'trigger' => $t->trigger, 'text' => $t->text, 'why' => $t->why,
                        'updated_at' => $t->updated_at?->toIso8601String()])->values()->all(),
                'quiz' => $lesson->quiz ? [
                    'pass_pct' => $lesson->quiz->passThreshold(),
                    'questions' => $lesson->quiz->questions->map(fn ($q) => [
                        'id' => $q->id,
                        'type' => $q->type,
                        'prompt' => $q->prompt,
                        'options' => $q->options->map(fn ($o) => ['id' => $o->id, 'label' => $o->label])->values()->all(),
                    ])->values()->all(),
                ] : null,
            ])
            ->sortBy('sort_order')
            ->values()
            ->all();

        return $this->success([
            'uuid' => $path->uuid,
            'title' => $path->title,
            'description' => $path->description,
            'updated_at' => $path->updated_at?->toIso8601String(),
            'lessons' => $lessons,
        ], 'Kurs geladen');
    }

    /**
     * POST /api/academy/learner/lessons/{uuid}/complete
     * Lektion ohne Quiz abschließen. Lektionen mit Quiz schließt nur das bestandene Quiz ab.
     */
    public function complete(Request $request, string $uuid)
    {
        $user = Auth::user();
        $lesson = $this->lesson($uuid);
        if (! $lesson) {
            return $this->notFound('Lektion nicht gefunden.');
        }
        if ($lesson->quiz()->exists()) {
            return $this->error('Diese Lektion schließt das Quiz ab (POST …/quiz).', null, 422);
        }
        app(AcademyProgressService::class)->complete($user->id, $lesson);

        return $this->success(['uuid' => $lesson->uuid, 'completed' => true], 'Lektion abgeschlossen');
    }

    /**
     * POST /api/academy/learner/lessons/{uuid}/quiz  { answers: { <question_id>: [<option_id>, …] } }
     * Quiz abgeben — bestanden schließt die Lektion ab (wie in der Oberfläche).
     */
    public function quiz(Request $request, string $uuid)
    {
        $user = Auth::user();
        $lesson = $this->lesson($uuid);
        $quiz = $lesson?->quiz()->with('questions.options')->first();
        if (! $lesson || ! $quiz) {
            return $this->notFound('Quiz nicht gefunden.');
        }
        $data = $request->validate([
            'answers' => 'required|array',
            'answers.*' => 'array',
            'answers.*.*' => 'integer',
        ]);
        $answers = [];
        foreach ($quiz->questions as $q) {
            $answers[$q->id] = array_values(array_map('intval', (array) ($data['answers'][$q->id] ?? $data['answers'][(string) $q->id] ?? [])));
        }
        $outcome = app(AcademyQuizService::class)->submit($user->id, $quiz, $answers);
        $r = $outcome['result'];

        return $this->success([
            'passed' => (bool) $r['passed'],
            'score_pct' => (int) $r['score_pct'],
            'correct' => (int) $r['correct'],
            'total' => (int) $r['total'],
            // Erklärungen erst nach der Abgabe — wie in der Oberfläche.
            'explanations' => collect($r['per_question'])->map(fn ($p, $qid) => [
                'question_id' => (int) $qid, 'correct' => (bool) $p['correct'], 'explanation' => $p['explanation'],
            ])->values()->all(),
        ], $r['passed'] ? 'Quiz bestanden' : 'Quiz nicht bestanden');
    }

    protected function path(string $uuid): ?AcademyPath
    {
        $teamId = $this->teamId();

        return $teamId ? AcademyPath::query()
            ->where('team_id', $teamId)
            ->where('status', AcademyPath::STATUS_PUBLISHED)
            ->where('uuid', $uuid)
            ->first() : null;
    }

    protected function lesson(string $uuid): ?AcademyLesson
    {
        $teamId = $this->teamId();

        return $teamId ? AcademyLesson::query()
            ->where('team_id', $teamId)
            ->where('status', AcademyLesson::STATUS_PUBLISHED)
            ->where('uuid', $uuid)
            ->first() : null;
    }

    protected function teamId(): ?int
    {
        $user = Auth::user();

        return $user?->current_team_id ? (int) $user->current_team_id : null;
    }
}
