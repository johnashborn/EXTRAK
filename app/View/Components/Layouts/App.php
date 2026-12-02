<?php

namespace App\View\Components\Layouts;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * The signed-in BISU shell: header, sidebar, breadcrumbs, footer and toasts.
 * Usage: <x-layouts.app :title="..." :breadcrumbs="[['label' => ..., 'url' => ...]]">.
 */
class App extends Component
{
    /**
     * @param  array<int, array{label: string, url?: ?string}>  $breadcrumbs
     */
    public function __construct(
        public string $title,
        public array $breadcrumbs = [],
        public ?string $heading = null,
    ) {
        $this->heading ??= $title;
    }

    public function render(): View
    {
        return view('layouts.app');
    }
}
