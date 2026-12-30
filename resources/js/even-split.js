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
