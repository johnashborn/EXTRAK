{{-- Toasts. The session flash `status` shows on load; scripts add more with window.extrack.toast('Saved.'). --}}
<div class="toast-region" aria-live="polite" aria-atomic="false"
     x-data="{
        toasts: [],
        add(message, tone = 'success') {
            const id = Date.now() + Math.random();
            this.toasts.push({ id, message, tone, show: true });
            setTimeout(() => this.remove(id), 6000);
        },
        remove(id) {
            const toast = this.toasts.find((t) => t.id === id);
            if (!toast) return;
            toast.show = false;
            setTimeout(() => { this.toasts = this.toasts.filter((t) => t.id !== id); }, 500);
        },
     }"
     @extrack-toast.window="add($event.detail.message, $event.detail.tone)">
    @if (session('status'))
        <div class="toast" data-toast role="status" x-data="{ show: true }" x-show="show"
             x-init="setTimeout(() => show = false, 6000)" x-motion.toast.appear>
            <x-icon name="check-circle" class="toast-icon" />
            <p class="toast-text">{{ session('status') }}</p>
            <button type="button" class="toast-close" @click="show = false" aria-label="Dismiss">
                <x-icon name="x" />
            </button>
        </div>
    @endif
    <template x-for="toast in toasts" :key="toast.id">
        <div class="toast" :class="'toast-' + toast.tone" role="status" x-show="toast.show" x-motion.toast.appear>
            <x-icon name="check-circle" class="toast-icon" />
            <p class="toast-text" x-text="toast.message"></p>
            <button type="button" class="toast-close" @click="remove(toast.id)" aria-label="Dismiss">
                <x-icon name="x" />
            </button>
        </div>
    </template>
</div>
