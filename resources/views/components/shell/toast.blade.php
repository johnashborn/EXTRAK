{{-- Toasts. The session flash `status` shows on load; scripts add more with window.extrack.toast('Saved.'). --}}
<div class="toast-region" aria-live="polite" aria-atomic="false"
     x-data="{
        toasts: [],
        add(message, tone = 'success') {
            const id = Date.now() + Math.random();
            this.toasts.push({ id, message, tone });
            setTimeout(() => this.remove(id), 6000);
        },
        remove(id) { this.toasts = this.toasts.filter((t) => t.id !== id); },
     }"
     @extrack-toast.window="add($event.detail.message, $event.detail.tone)">
    @if (session('status'))
        <div class="toast" data-toast role="status" x-data="{ show: true }" x-show="show"
             x-init="setTimeout(() => show = false, 6000)" x-transition.opacity.duration.200ms>
            <x-icon name="check-circle" class="toast-icon" />
            <p class="toast-text">{{ session('status') }}</p>
            <button type="button" class="toast-close" @click="show = false" aria-label="Dismiss">
                <x-icon name="x" />
            </button>
        </div>
    @endif
    <template x-for="toast in toasts" :key="toast.id">
        <div class="toast" :class="'toast-' + toast.tone" role="status" x-transition.opacity.duration.200ms>
            <x-icon name="check-circle" class="toast-icon" />
            <p class="toast-text" x-text="toast.message"></p>
            <button type="button" class="toast-close" @click="remove(toast.id)" aria-label="Dismiss">
                <x-icon name="x" />
            </button>
        </div>
    </template>
</div>
