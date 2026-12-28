import schoolYear from './school-year.js';
import dayTimeline from './timeline.js';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('dayTimeline', dayTimeline);
    window.Alpine.data('schoolYear', schoolYear);
    // Counts from when the page last heard back, by this device's own clock.
    window.Alpine.data('freshness', () => ({
        old: false,
        init() {
            let heard = Date.now();
            const watcher = new MutationObserver(() => {
                heard = Date.now();
                this.old = false;
            });
            watcher.observe(this.$el, { attributes: true, attributeFilter: ['data-at'] });
            const timer = setInterval(() => (this.old = Date.now() - heard > 90_000), 5_000);
            // A phone stops the clock while it sleeps, so ask again on waking.
            const wake = () => document.visibilityState === 'visible' && this.$wire.$refresh();
            document.addEventListener('visibilitychange', wake);
            this.stop = () => {
                document.removeEventListener('visibilitychange', wake);
                watcher.disconnect();
                clearInterval(timer);
            };
        },
        destroy() {
            this.stop();
        },
    }));
});

// Copies the text of the element a [data-copy] button points at.
document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-copy]');

    if (!button) {
        return;
    }

    const source = document.querySelector(button.dataset.copy);
    const label = button.querySelector('[data-label]');

    try {
        await navigator.clipboard.writeText(source.textContent.trim());
        label.textContent = 'Copied';
    } catch {
        getSelection().selectAllChildren(source);
        label.textContent = 'Press copy';
    }

    setTimeout(() => (label.textContent = 'Copy'), 2000);
});
