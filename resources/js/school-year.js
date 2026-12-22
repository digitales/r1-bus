// Arrow keys on the school year calendar. Livewire draws it and changes a day.
const STEPS = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 };

/**
 * The next day that can be pressed, going the way of the arrow. Sideways skips
 * over weekends and holidays, and up and down keep to the same weekday.
 *
 * @param {string[]} dates the days that can be pressed, in order, as YYYY-MM-DD
 */
export function nextDay(dates, from, key) {
    const step = STEPS[key];
    const days = (date) => Date.parse(date) / 86_400_000;
    const fits = (date) => (days(date) - days(from)) * step > 0 && (days(date) - days(from)) % step === 0;
    const ahead = dates.filter(fits);

    return (step > 0 ? ahead[0] : ahead.at(-1)) ?? null;
}

export default () => ({
    press(event) {
        const day = event.target.closest('button[data-date]');

        if (day) {
            this.$wire.toggleDay(day.dataset.date);
        }
    },

    move(event) {
        const day = event.target.closest('button[data-date]');

        if (!day || !(event.key in STEPS)) {
            return;
        }

        event.preventDefault();
        const buttons = [...this.$root.querySelectorAll('button[data-date]')];
        const next = nextDay(buttons.map((button) => button.dataset.date), day.dataset.date, event.key);

        if (next) {
            this.$root.querySelector(`button[data-date="${next}"]`).focus();
        }
    },
});
