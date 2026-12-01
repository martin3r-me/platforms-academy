<?php

namespace Platform\Academy\Livewire\Topic;

use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Platform\Academy\Models\AcademyLesson;
use Platform\Academy\Models\AcademyTopic;
use Platform\Academy\Services\AcademyProgressService;
use Illuminate\Database\Eloquent\Model;
use Platform\Core\Livewire\Concerns\HasPageContext;

class Show extends Component
{
    use HasPageContext;

    /** In render() geladen — Seitenkontext für Kontext-Panel/Terminal (HasPageContext). */
    protected ?Model $pageModel = null;
    protected array $pageModelOptions = [];

    public string $uuid;

    public function mount(string $uuid): void
    {
        $this->uuid = $uuid;
    }

    protected function pageContext(): ?Model
    {
        return $this->pageModel;
    }

    protected function pageContextOptions(): array
    {
        return $this->pageModelOptions;
    }

    public function render()
    {
        $user = Auth::user();
        $topic = AcademyTopic::query()
            ->where('uuid', $this->uuid)
            ->where('team_id', $user->currentTeam->id)
            ->firstOrFail();

        $lessons = $topic->lessons()
            ->where('status', AcademyLesson::STATUS_PUBLISHED)
            ->get();

        $progress = app(AcademyProgressService::class);
        $completedIds = $progress->completedLessonIdsForUser($user->id, $lessons->pluck('id')->all());
        $completedSet = array_flip($completedIds);

        $total = $lessons->count();
        $done = count($completedSet);
        $pct = $total > 0 ? (int) round($done / $total * 100) : 0;

        $this->pageModel = $topic;
        $this->pageModelOptions = [
            'subject' => 'Academy: ' . $topic->title,
            'description' => $topic->description,
            'url' => route('academy.topics.show', ['uuid' => $topic->uuid]),
            'source' => 'academy.topics.show',
            'recipients' => [],
            'meta' => ['view_type' => 'show', 'resource' => 'topic'],
        ];

        return view('academy::livewire.topic.show', [
            'topic' => $topic,
            'lessons' => $lessons,
            'completedSet' => $completedSet,
            'total' => $total,
            'done' => $done,
            'pct' => $pct,
        ])->layout('platform::layouts.app');
    }
}
