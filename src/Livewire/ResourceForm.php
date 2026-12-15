<?php

namespace LaraAdmin\Livewire;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use LaraAdmin\Panel;
use LaraAdmin\Resource;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class ResourceForm extends Component
{
    use WithFileUploads;

    #[Locked]
    public string $resourceKey;

    #[Locked]
    public ?string $recordId = null;

    public array $data = [];

    public function mount(): void
    {
        [$r, $model] = $this->record();
        $this->data = collect(Panel::form($r, $model)['fields'])->mapWithKeys(fn ($f) => [$f['name'] => $f['value']])->all();
    }

    public function save()
    {
        [$r, $model] = $this->record();

        try {
            $model = Panel::save($r, $model, $this->data);
        } catch (ValidationException $e) {
            $this->dispatch('la-toast', type: 'error', message: Panel::errorMessage($e->validator->errors()));

            throw $e;
        }

        [$type, $message] = Panel::savedToast($r, $model);
        session()->flash($type, $message);

        return $this->redirect(route('lara-admin.index', $this->resourceKey));
    }

    public function render()
    {
        [$r, $model] = $this->record();

        return view('lara-admin::livewire.form', Panel::form($r, $model));
    }

    /** @return array{0: resource, 1: Model} authorized on every request, not only on mount */
    private function record(): array
    {
        $r = Panel::resource($this->resourceKey);
        $model = $this->recordId ? $r::$model::findOrFail($this->recordId) : new ($r::$model);
        Panel::authorize($this->recordId ? 'update' : 'create', $this->recordId ? $model : $r::$model);

        return [$r, $model];
    }
}
