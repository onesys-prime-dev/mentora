/**
 * The role chips above the calendar and the schedule (D28): one toggle per source of events (a role, or one child
 * for a parent), coloured with the role's token so the chips double as the legend. Pressing one hides or shows that
 * source's events on this page only: nothing is fetched again and nothing is remembered (no storage, no cookie, never
 * saved as a role). With fewer than two sources there are no chips.
 */

/** Full class names, so Tailwind sees them (tokens in app.css, with dark values). */
const TONES = {
    instructor: { chip: "aria-pressed:border-role-instructor aria-pressed:bg-role-instructor-tint aria-pressed:text-role-instructor", dot: "bg-role-instructor", edge: "border-l-2 border-role-instructor" },
    student: { chip: "aria-pressed:border-role-student aria-pressed:bg-role-student-tint aria-pressed:text-role-student", dot: "bg-role-student", edge: "border-l-2 border-role-student" },
    chairperson: { chip: "aria-pressed:border-role-chairperson aria-pressed:bg-role-chairperson-tint aria-pressed:text-role-chairperson", dot: "bg-role-chairperson", edge: "border-l-2 border-role-chairperson" },
    parent: { chip: "aria-pressed:border-role-parent aria-pressed:bg-role-parent-tint aria-pressed:text-role-parent", dot: "bg-role-parent", edge: "border-l-2 border-role-parent" },
};

/** A parent's second and later children (the first keeps the parent's colour), so the chips and events tell them apart. */
const CHILD_TONES = [
    TONES.parent,
    { chip: "aria-pressed:border-role-child-b aria-pressed:bg-role-child-b-tint aria-pressed:text-role-child-b", dot: "bg-role-child-b", edge: "border-l-2 border-role-child-b" },
    { chip: "aria-pressed:border-role-child-c aria-pressed:bg-role-child-c-tint aria-pressed:text-role-child-c", dot: "bg-role-child-c", edge: "border-l-2 border-role-child-c" },
];

const toneOf = (sources, source) => source.role === "parent"
    ? CHILD_TONES[sources.filter((s) => s.role === "parent").indexOf(source) % CHILD_TONES.length]
    : TONES[source.role] || TONES.chairperson;

const escapeHtml = (text) => String(text).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]);

/**
 * @param {HTMLElement|null} container  the [data-role-chips] row
 * @param {Array<{key: string, role: string, label: string}>} sources  in display order
 * @param {(hidden: Set<string>) => void} onChange  called with the hidden source keys after every press
 * @param {string|null} only  the one source to start pressed (a child's old calendar page); every one when null or unknown
 * @returns {Set<string>} the source keys hidden to start with
 */
export function renderRoleChips(container, sources, onChange, only = null)
{
    if (!container) {
        return new Set();
    }

    const pressed = (key) => !only || !sources.some((s) => s.key === only) || key === only;

    container.hidden = sources.length < 2;
    container.innerHTML = container.hidden ? "" : sources.map((source) => {
        const tone = toneOf(sources, source);

        return `<button type="button" data-role-chip="${escapeHtml(source.key)}" aria-pressed="${pressed(source.key)}"
            class="inline-flex items-center gap-1.5 rounded-full border border-neutral/70 bg-transparent px-3 py-1 text-xs font-semibold text-neutral transition pointer-coarse:min-h-11 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand/50 ${tone.chip}">
            <span class="h-2 w-2 shrink-0 rounded-full ${tone.dot}" aria-hidden="true"></span>${escapeHtml(source.label)}</button>`;
    }).join("");

    container.querySelectorAll("[data-role-chip]").forEach((chip) => {
        chip.addEventListener("click", () => {
            chip.setAttribute("aria-pressed", chip.getAttribute("aria-pressed") === "true" ? "false" : "true");
            onChange(hiddenSources(container));
        });
    });

    return hiddenSources(container);
}

/** The source keys whose chip is not pressed. */
export function hiddenSources(container)
{
    return new Set([...(container?.querySelectorAll('[data-role-chip][aria-pressed="false"]') ?? [])].map((chip) => chip.dataset.roleChip));
}

/** The events still shown: a personal reminder (no source) always is. */
export function visibleEvents(events, hidden)
{
    return events.filter((event) => !event.source || !hidden.has(event.source));
}

/** The left edge in the role's colour, for an event of a source (none with one source). */
export function sourceEdge(sources, key)
{
    const source = sources.length > 1 ? sources.find((s) => s.key === key) : null;

    return source ? toneOf(sources, source).edge : "";
}
