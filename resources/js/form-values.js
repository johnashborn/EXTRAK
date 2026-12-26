/** One form value as text: trimmed, numbers written one way ("017" is 17), nothing as ''. */
function normalise(value) {
    const text = String(value ?? '').trim();

    return text !== '' && Number.isFinite(Number(text)) ? String(Number(text)) : text;
}

/** Whether a form's current values are still the ones it started with, in the same order. Blank equals only blank. */
export function sameValues(initial, current) {
    return initial.length === current.length && initial.every((value, i) => normalise(value) === normalise(current[i]));
}
