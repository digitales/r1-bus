// Moves and resizes the blocks of the reader's day timeline. Livewire draws it;
// this changes a block while it is dragged and hands the new times back.
const STEP = 5;
const SHORTEST = 5;

const clamp = (value, low, high) => Math.min(Math.max(value, low), high);
const clock = (minutes) => [Math.floor(minutes / 60), minutes % 60].map((part) => String(part).padStart(2, '0')).join(':');

/**
 * The blocks that change when one is moved, or one of its edges is. Blocks stop
 * at their neighbours, and an edge two blocks share moves for both.
 *
 * @param {{index: number, start: number, end: number}[]} blocks in minutes from midnight
 * @param {'move'|'start'|'end'} part
 */
export function drag(blocks, index, part, delta, from, to) {
    const block = blocks.find((other) => other.index === index);
    const before = blocks.filter((other) => other !== block && other.end <= block.start).sort((a, b) => b.end - a.end)[0];
    const after = blocks.filter((other) => other !== block && other.start >= block.end).sort((a, b) => a.start - b.start)[0];
    // 24:00 is not a time the settings can hold.
    const last = Math.min(to, 1439);

    if (part === 'move') {
        const low = (before?.end ?? from) - block.start;
        const high = (after?.start ?? last) - block.end;
        const by = low > high ? 0 : clamp(Math.round(delta / STEP) * STEP, low, high);

        return by === 0 ? [] : [{ index, start: block.start + by, end: block.end + by }];
    }

    const neighbour = part === 'start' ? before : after;
    const shared = neighbour && (part === 'start' ? neighbour.end === block.start : neighbour.start === block.end);
    const low = part === 'end' ? block.start + SHORTEST : shared ? neighbour.start + SHORTEST : before?.end ?? from;
    const high = part === 'start' ? block.end - SHORTEST : shared ? neighbour.end - SHORTEST : after?.start ?? last;
    const edge = low > high ? block[part] : clamp(Math.round((block[part] + delta) / STEP) * STEP, low, high);

    if (edge === block[part]) {
        return [];
    }

    const changed = [{ index, start: block.start, end: block.end, [part]: edge }];

    if (shared) {
        changed.push({ index: neighbour.index, start: neighbour.start, end: neighbour.end, [part === 'start' ? 'end' : 'start']: edge });
    }

    return changed;
}

/**
 * Where a new block goes when a gap is pressed at this time: an hour, or what
 * is left of the gap.
 */
export function fit(at, start, end) {
    const from = clamp(Math.floor(at / 15) * 15, start, Math.max(start, end - 15));

    return [from, Math.min(from + 60, end, 1439)];
}

export default () => ({
    timer: null,
    pending: new Map(),

    get from() { return Number(this.$root.dataset.from); },
    get to() { return Number(this.$root.dataset.to); },

    minutesPerPixel() {
        return (this.to - this.from) / this.$root.getBoundingClientRect().height;
    },

    blocks() {
        return [...this.$root.querySelectorAll('[data-block]')].map((el) => ({
            index: Number(el.dataset.block), start: Number(el.dataset.start), end: Number(el.dataset.end),
        }));
    },

    show(blocks) {
        for (const { index, start, end } of blocks) {
            const el = this.$root.querySelector(`[data-block="${index}"]`);
            el.dataset.start = start;
            el.dataset.end = end;
            el.style.top = `calc(${start - this.from} * var(--minute))`;
            el.style.height = `calc(${end - start} * var(--minute))`;
            el.querySelector('[data-time]').textContent = `${clock(start)} to ${clock(end)}`;
            this.pending.set(index, { start, end });
        }
    },

    save() {
        clearTimeout(this.timer);

        if (this.pending.size === 0) {
            return;
        }

        for (const [index, { start, end }] of this.pending) {
            this.$wire.set(`form.periods.${index}.start`, clock(start), false);
            this.$wire.set(`form.periods.${index}.end`, clock(end), false);
        }

        this.pending.clear();
        this.$wire.$refresh();
    },

    grab(event) {
        const el = event.target.closest('[data-block]');

        // On a touch screen the first tap opens a block and only then can it be
        // dragged, so the page still scrolls.
        if (!el || event.button !== 0 || (event.pointerType === 'touch' && el.ariaPressed !== 'true')) {
            return;
        }

        const part = event.target.closest('[data-edge]')?.dataset.edge ?? 'move';
        const original = this.blocks();
        const index = Number(el.dataset.block);
        const scale = this.minutesPerPixel();
        const top = event.clientY + window.scrollY;
        const stop = new AbortController();

        el.setPointerCapture(event.pointerId);
        el.addEventListener('pointermove', (move) => {
            const changed = drag(original, index, part, (move.clientY + window.scrollY - top) * scale, this.from, this.to);
            this.show([...original.filter((block) => this.pending.has(block.index)), ...changed]);
        }, { signal: stop.signal });

        for (const type of ['pointerup', 'pointercancel']) {
            el.addEventListener(type, () => {
                stop.abort();
                this.save();
            }, { signal: stop.signal });
        }
    },

    nudge(event) {
        const el = event.target.closest('[data-block]');
        const delta = { ArrowUp: -STEP, ArrowDown: STEP }[event.key];

        if (!el || !delta) {
            return;
        }

        event.preventDefault();
        this.show(drag(this.blocks(), Number(el.dataset.block), event.shiftKey ? 'end' : 'move', delta, this.from, this.to));
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.save(), 500);
    },

    add(event, start, end) {
        const inside = event.clientY - event.currentTarget.getBoundingClientRect().top;
        // The keyboard presses a button without a place on it.
        const at = event.detail === 0 ? start : start + inside * this.minutesPerPixel();
        this.$wire.addBlock(...fit(at, start, end).map(clock));
    },
});
