/**
 * Soft edges on vertical scrollers (H13): every `.scroll-area` gets data-fade-top / data-fade-bottom while there is
 * more content above / below what shows; app.css turns them into a mask, so a list that does not scroll, or is at
 * its end, keeps a sharp edge on that side. The same idea as shared/scroll-x.js, for the other axis.
 */

const bound = new WeakSet();

function measure(el) {
    const max = el.scrollHeight - el.clientHeight;

    // A sub-pixel tolerance: fractional scrollTop never quite reaches max.
    el.toggleAttribute("data-fade-top", el.scrollTop > 1);
    el.toggleAttribute("data-fade-bottom", max > 1 && el.scrollTop < max - 1);
}

/** Wires every `.scroll-area` under `root` (each once; safe to call again after a swap). */
export function bindScrollFade(root = document) {
    for (const el of root.querySelectorAll(".scroll-area")) {
        if (bound.has(el)) {
            continue;
        }

        bound.add(el);
        el.addEventListener("scroll", () => measure(el), { passive: true });

        if (typeof ResizeObserver !== "undefined") {
            const observer = new ResizeObserver(() => measure(el));

            observer.observe(el);

            for (const child of el.children) {
                observer.observe(child);
            }
        }

        // Rows added later (a swapped list, a loaded card) change the height too.
        if (typeof MutationObserver !== "undefined") {
            new MutationObserver(() => measure(el)).observe(el, { childList: true, subtree: true });
        }

        measure(el);
    }
}

if (typeof document !== "undefined") {
    bindScrollFade(document);
    document.addEventListener("content:swapped", () => bindScrollFade(document));
}
