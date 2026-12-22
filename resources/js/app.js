import schoolYear from './school-year.js';
import dayTimeline from './timeline.js';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('dayTimeline', dayTimeline);
    window.Alpine.data('schoolYear', schoolYear);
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
