<?php

namespace App\View\Components\Layouts;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/** The shell for signed-out pages (sign-in, invites, terms): university header and footer, no sidebar. */
class Guest extends Component
{
    public function __construct(public string $title, public bool $wide = false) {}

    public function render(): View
    {
        return view('layouts.guest');
    }
}
