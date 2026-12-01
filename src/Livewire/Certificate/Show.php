<?php

namespace Platform\Academy\Livewire\Certificate;

use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Platform\Academy\Models\AcademyCertificate;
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

        $certificate = AcademyCertificate::query()
            ->where('uuid', $this->uuid)
            ->where('team_id', $user->currentTeam->id)
            ->with(['path.category', 'user'])
            ->firstOrFail();

        $this->pageModel = $certificate;
        $this->pageModelOptions = [
            'subject' => 'Zertifikat: ' . ($certificate->path?->title ?? ''),
            'description' => 'Abschlusszertifikat ' . $certificate->serial,
            'url' => route('academy.certificates.show', ['uuid' => $certificate->uuid]),
            'source' => 'academy.certificates.show',
            'recipients' => [],
            'meta' => ['view_type' => 'show', 'resource' => 'certificate'],
        ];

        return view('academy::livewire.certificate.show', [
            'certificate' => $certificate,
            'path' => $certificate->path,
            'holder' => $certificate->user,
            'accentColor' => $certificate->path?->coverColor() ?? '#4F46E5',
        ])->layout('platform::layouts.app');
    }
}
