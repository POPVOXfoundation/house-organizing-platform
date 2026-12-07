<?php

namespace App\Livewire;

use App\Services\BackboneClient;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use RuntimeException;

#[Layout('layouts.public')]
class CommitteeWorkbench extends Component
{
    public string $committeeId = 'HSIF';

    #[Url]
    public string $view = 'D';

    #[Url]
    public string $tab = 'overview';

    #[Url(as: 'feed')]
    public string $oversightFilter = 'all';

    public string $jurisdictionSearch = '';

    public string $knowledgeSearch = '';

    public string $witnessSearch = '';

    public function mount(string $committee = 'HSIF'): void
    {
        $this->committeeId = strtoupper($committee);
        $this->view = strtoupper($this->view) === 'R' ? 'R' : 'D';
        $this->tab = $this->normalizeTab($this->tab);
    }

    public function setView(string $party): void
    {
        $this->view = strtoupper($party) === 'R' ? 'R' : 'D';
    }

    public function setTab(string $tab): void
    {
        $this->tab = $this->normalizeTab($tab);
    }

    protected function normalizeTab(string $tab): string
    {
        $aliases = ['rosters' => 'roster', 'actions' => 'overview', 'kb' => 'knowledge'];
        $tab = $aliases[strtolower(trim($tab))] ?? strtolower(trim($tab));
        $allowed = ['overview', 'roster', 'jurisdiction', 'hearings', 'oversight', 'knowledge'];

        return in_array($tab, $allowed, true) ? $tab : 'overview';
    }

    public function setOversightFilter(string $filter): void
    {
        $allowed = ['all', 'regulations', 'court_cases', 'reports_due', 'gao_reports', 'crs_reports', 'cbo_reports', 'letters'];
        $this->oversightFilter = in_array($filter, $allowed, true) ? $filter : 'all';
    }

    public function switchCommittee(string $id): void
    {
        $id = strtoupper(trim($id));
        if ($id === '') {
            return;
        }

        $this->redirectRoute('committees.show', [
            'committee' => $id,
            'view' => $this->view,
            'tab' => $this->tab,
        ], navigate: true);
    }

    public function render(BackboneClient $backbone): View
    {
        $this->tab = $this->normalizeTab($this->tab);
        $allCommittees = [];
        $workbench = null;
        $meta = [];
        $error = null;

        try {
            $allCommittees = $backbone->committeesOverview()['data'] ?? [];
            $response = $backbone->committeeWorkbench($this->committeeId, $this->view);
            $workbench = $response['data'] ?? null;
            $meta = $response['meta'] ?? [];
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
        }

        $title = $workbench['committee']['name'] ?? $this->committeeId;

        return view('livewire.committee-workbench', [
            'allCommittees' => $allCommittees,
            'workbench' => $workbench,
            'meta' => $meta,
            'error' => $error,
            'isMajority' => $this->view === 'D',
        ])->title($title);
    }
}
