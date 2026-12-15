<?php

namespace LaraAdmin\Livewire;

use Illuminate\Validation\ValidationException;
use LaraAdmin\Panel;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class ResourceIndex extends Component
{
    use WithPagination;

    #[Locked]
    public string $resourceKey;

    #[Url]
    public string $search = '';

    #[Url]
    public ?string $sort = null;

    #[Url]
    public string $direction = 'asc';

    /** @var array<string, string> chosen filter values; "filters" in the URL, like the other frontends */
    #[Url(as: 'filters')]
    public array $filterValues = [];

    /** @var array<int, string> ids of the ticked rows */
    public array $selected = [];

    public string $action = '';

    #[Url(as: 'per_page')]
    public ?int $perPage = null;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilterValues(): void
    {
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->resetPage();
    }

    public function sortBy(string $column): void
    {
        $this->direction = $this->sort === $column && $this->direction === 'asc' ? 'desc' : 'asc';
        $this->sort = $column;
        $this->resetPage();
    }

    public function runAction(): void
    {
        $r = Panel::resource($this->resourceKey);

        try {
            $this->toast('success', Panel::runAction($r, $this->action, $this->selected));
        } catch (ValidationException $e) {
            $this->toast('error', Panel::errorMessage($e->validator->errors()));

            throw $e;
        }

        $this->selected = [];
    }

    public function delete(string $id): void
    {
        $r = Panel::resource($this->resourceKey);
        $model = $r::$model::findOrFail($id);
        Panel::authorize('delete', $model);
        $title = $r->title($model);
        Panel::delete($r, $model);

        $this->toast('success', Panel::deletedMessage($r, $title));
    }

    /** Shows a toast in the browser; the toaster script in the page head listens for "la-toast". */
    private function toast(string $type, string $message): void
    {
        $this->dispatch('la-toast', type: $type, message: $message);
    }

    public function render()
    {
        $r = Panel::resource($this->resourceKey);
        Panel::authorize('viewAny', $r::$model);

        $props = Panel::index($r, $this->search, $this->sort, $this->direction, $this->filterValues, $this->perPage);
        $this->action = $this->action !== '' ? $this->action : ($props['actions'][0]['key'] ?? '');

        return view('lara-admin::livewire.index', $props);
    }
}
