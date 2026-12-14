{{-- The phone page: its own minimal layout (no shell, no sign-in). The link's token is the key. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#330066">
    <meta name="robots" content="noindex">
    <title>Scan a report · EXTRACK</title>
    @include('partials.favicons')
    @vite(['resources/css/app.css', 'resources/js/scan-phone.js'])
</head>
<body class="phone-scan">
<header class="phone-head">
    <x-brand-mark />
    <span class="brand-name" translate="no">EXTRACK</span>
</header>

<main class="phone-main">
    <h1>{{ $title }}</h1>

    @if ($message)
        <p class="phone-message {{ $done ? 'is-done' : '' }}" role="status">{{ $message }}</p>
    @else
        <div data-scan-phone
             data-pages-url="{{ $urls['pages'] }}"
             data-finish-url="{{ $urls['finish'] }}"
             data-page-ids='@json($pageIds)'
             data-max-pages="{{ $maxPages }}"
             data-max-px="{{ config('extrack.scan.page_max_px') }}"
             x-data="scanPhone" x-cloak>
            <p class="phone-error" role="alert" x-show="error" x-text="error"></p>

            <ol class="phone-pages" x-show="pages.length">
                <template x-for="(page, index) in pages" :key="page.id">
                    <li class="phone-page" :class="{ 'is-failed': page.status === 'failed' }">
                        <img x-show="page.thumb" :src="page.thumb" alt="">
                        <span class="phone-page-number" x-text="index + 1"></span>
                        <span class="phone-page-state" x-show="page.status === 'uploading'">Sending…</span>
                        <button type="button" class="phone-page-retry" x-show="page.status === 'failed'" @click="retry(page)">Try again</button>
                        <button type="button" class="phone-page-remove" :aria-label="'Remove page ' + (index + 1)" @click="remove(page)" :disabled="busy">&times;</button>
                    </li>
                </template>
            </ol>

            <input type="file" accept="image/*" capture="environment" hidden x-ref="camera" @change="picked($event)" @cancel="replaceLast = false">

            <div class="phone-actions">
                <button type="button" class="btn btn-primary btn-block btn-lg" @click="addPage()" :disabled="busy || pages.length >= max"
                        x-text="pages.length ? 'Add next page' : 'Take a photo of page 1'">Take a photo of page 1</button>
                <p class="phone-hint" x-show="pages.length >= max" x-text="'That is the most pages allowed (' + max + ').'"></p>
                <button type="button" class="btn btn-secondary btn-block btn-lg" x-show="pages.length" @click="retake()" :disabled="busy">Retake</button>
                <button type="button" class="btn btn-accent btn-block btn-lg" x-show="pages.length" @click="finish()" :disabled="busy || pending > 0">Send to computer</button>
            </div>
        </div>
    @endif
</main>
</body>
</html>
