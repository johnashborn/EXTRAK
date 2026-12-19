{{-- The dark mode button; partials/theme.blade.php makes it work. The icon shows what a press gives. --}}
<button type="button" {{ $attributes->merge(['class' => 'icon-button']) }} data-theme-toggle aria-label="Dark mode" aria-pressed="false" title="Light or dark">
    <x-icon name="moon" class="icon theme-moon" /><x-icon name="sun" class="icon theme-sun" />
</button>
