<?php

namespace App\Livewire;

use App\Services\BackboneClient;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use RuntimeException;

#[Layout('layouts.public')]
#[Title('House Committees — 120th Congress')]
class CommitteeDirectory extends Component
{
    #[Url]
    public string $search = '';

    #[Url]
    public string $view = 'D';

    public function setView(string $party): void
    {
        $this->view = strtoupper($party) === 'R' ? 'R' : 'D';
    }

    public function render(BackboneClient $backbone): View
    {
        $committees = [];
        $meta = [];
        $error = null;

        try {
            $response = $backbone->committeesOverview();
            $committees = $response['data'] ?? [];
            $meta = $response['meta'] ?? [];
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
        }

        if ($this->search !== '') {
            $needle = mb_strtolower(trim($this->search));
            $committees = array_values(array_filter(
                $committees,
                fn (array $c) => str_contains(mb_strtolower($c['name']), $needle)
                    || str_contains(mb_strtolower($c['id']), $needle),
            ));
        }

        return view('livewire.committee-directory', [
            'committees' => $committees,
            'meta' => $meta,
            'error' => $error,
        ]);
    }
}
