{{-- The phone page: its own minimal layout (no shell, no sign-in). The link's token is the key. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#330066">
    <meta name="robots" content="noindex">
    <title>Scan with your phone · EXTRACK</title>
    @include('partials.favicons')
    @include('partials.theme')
    @vite(['resources/css/app.css', 'resources/js/scan-phone.js'])
</head>
<body class="phone-scan">
<header class="phone-head">
    <x-brand-mark />
    <span class="brand-name" translate="no">EXTRACK</span>
</header>

<main class="phone-main">
    @if ($message)
        <h1>{{ $title }}</h1>
        <p class="phone-message {{ $done ? 'is-done' : '' }}" role="status">{{ $message }}</p>
    @else
        <div data-scan-phone
             data-pages-url="{{ $urls['pages'] }}"
             data-finish-url="{{ $urls['finish'] }}"
             data-page-ids='@json($pageIds)'
             data-max-pages="{{ $maxPages }}"
             data-max-px="{{ config('extrack.scan.page_max_px') }}"
             x-data="scanPhone" x-cloak>
            <input type="file" accept="image/*" capture="environment" hidden x-ref="camera"
                   @change="picked($event)" @cancel="if (step === 'pages') replaceLast = false">

            {{-- The pages that were kept. --}}
            <div class="phone-list" :hidden="step !== 'pages'">
                <h1>{{ $title }}</h1>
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

                <p class="phone-hint" x-show="!pages.length">Lay the page flat in good light and fit all of it in the photo. Tap the page on your screen to focus.</p>

                <div class="phone-actions">
                    <button type="button" id="phone-pages" class="btn btn-primary btn-block btn-lg" @click="addPage()" :disabled="busy || pages.length >= max"
                            x-text="pages.length ? 'Add next page' : 'Take a photo of page 1'">Take a photo of page 1</button>
                    <p class="phone-hint" x-show="pages.length >= max" x-text="'That is the most pages allowed (' + max + ').'"></p>
                    <button type="button" class="btn btn-secondary btn-block btn-lg" x-show="pages.length" @click="retake()" :disabled="busy" x-text="'Retake page ' + pages.length"></button>
                    <button type="button" class="btn btn-accent btn-block btn-lg" x-show="pages.length" @click="finish()" :disabled="busy || pending > 0">Send to computer</button>
                </div>
            </div>

            {{-- The scan of one photo: keep it, change it or take the photo again. --}}
            <section class="phone-sheet" :hidden="step !== 'look'" aria-labelledby="phone-look">
                <header class="phone-sheet-head">
                    <h2 id="phone-look" tabindex="-1" x-text="'Page ' + number"></h2>
                    <button type="button" class="btn btn-ghost" @click="leave()" :disabled="busy">Cancel</button>
                </header>

                <div class="phone-stage" :class="{ 'is-closer': closer }" x-ref="stage">
                    <div class="phone-shot" :class="{ 'is-working': working }">
                        <div x-show="!scan" x-effect="$el.replaceChildren(...(view ? [view] : []))"></div>
                        <button type="button" class="phone-scan-page" x-show="scan" :aria-pressed="closer" @click="lookCloser($event)">
                            <img :src="scan?.url" :alt="'Page ' + number + ', larger'">
                        </button>
                    </div>
                </div>

                <p class="phone-note" role="status" :class="{ 'is-warning': !working && (error || scan?.advice) }"
                   x-text="working || error || scan?.advice || 'Tap the page to check that its text is easy to read.'"></p>

                <div class="phone-tools" x-show="!plain">
                    <button type="button" class="btn btn-secondary" @click="fixCorners()" :disabled="waiting">Fix corners</button>
                    <button type="button" class="btn btn-secondary" @click="turn()" :disabled="waiting">Turn</button>
                    <label class="choice"><input type="checkbox" x-model="cleaned" @change="make()" :disabled="waiting"> Clean up</label>
                </div>

                <div class="phone-bar">
                    <button type="button" class="btn btn-secondary btn-lg" @click="$refs.camera.click()" :disabled="busy">Retake</button>
                    <button type="button" class="btn btn-primary btn-lg" @click="keep()" :disabled="waiting || !scan">Keep this page</button>
                </div>
            </section>

            {{-- The corners of the page in the photo, for when the scanner did not find them or got them wrong. --}}
            <section class="phone-sheet" :hidden="step !== 'corners'" x-data="cornerEditor" aria-labelledby="phone-corners">
                <header class="phone-sheet-head">
                    <h2 id="phone-corners" tabindex="-1" aria-live="polite" x-text="crossed() ? 'Put each dot on its own corner' : 'Drag the dots to the corners'"></h2>
                    <button type="button" class="btn btn-ghost" @click="leave()">Cancel</button>
                </header>

                <div class="phone-stage has-dots">
                    <div class="phone-shot">
                        <canvas x-ref="photo"></canvas>
                        <svg class="phone-outline" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                            <path class="phone-outside" fill-rule="evenodd" :d="'M0 0H100V100H0Z' + outline()"/>
                            <path class="phone-edge" :class="{ 'is-crossed': crossed() }" :d="outline()"/>
                        </svg>
                        <template x-for="(name, k) in names" :key="k">
                            <button type="button" class="phone-dot" :aria-label="name + '. Move it with the arrow keys.'"
                                    :style="{ left: corners[k][0] * 100 + '%', top: corners[k][1] * 100 + '%' }"
                                    @touchstart.prevent @pointerdown="grab(k, $event)" @pointermove="drag(k, $event)"
                                    @pointerup="letGo()" @pointercancel="letGo()" @keydown="nudge(k, $event)" @blur="letGo()"></button>
                        </template>
                        <canvas class="phone-loupe" width="264" height="264" x-ref="loupe" x-show="held !== null"
                                :class="{ 'is-left': held !== null && corners[held][0] > 0.5 }"></canvas>
                    </div>
                </div>

                <p class="phone-note" x-show="!scan">The edges of the page were not clear in this photo.</p>

                <div class="phone-tools">
                    <button type="button" class="btn btn-ghost" @click="useWholePhoto()">Use the whole photo</button>
                </div>

                <div class="phone-bar">
                    <button type="button" class="btn btn-secondary btn-lg" x-show="scan" @click="leaveCorners()">Back</button>
                    <button type="button" class="btn btn-secondary btn-lg" x-show="!scan" @click="$refs.camera.click()">Retake</button>
                    <button type="button" class="btn btn-primary btn-lg" @click="useCorners()" :disabled="crossed()">Use these corners</button>
                </div>
            </section>
        </div>
    @endif
</main>
</body>
</html>
