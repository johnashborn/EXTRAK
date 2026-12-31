/** Whether there is anything to split: a whole total above zero, and somewhere to put it. */
export function canSplit(total, count) {
    const number = Number(total);

    return Number.isInteger(number) && number > 0 && count > 0;
}

/**
 * Splits a whole-number total into `count` whole numbers as equal as they can be; the remainder goes one each to the
 * first entries.
 */
export function evenSplit(total, count) {
    const base = Math.floor(total / count);
    const extra = total - base * count;

    return Array.from({ length: count }, (_, i) => base + (i < extra ? 1 : 0));
}

/** The shares after an even split: rows marked in `skip` keep what they have, and the total goes to the others. */
export function splitShares(total, shares, skip = []) {
    const split = evenSplit(total, shares.filter((_, i) => !skip[i]).length);

    return shares.map((share, i) => (skip[i] ? share : split.shift()));
}
