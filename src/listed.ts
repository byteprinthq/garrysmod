/** Words of their own direction inside a sentence of the page. In Arabic "v1.4.0." would lose its full stop to the other end. */
export const apart = (one: string, locale: string) => (locale.startsWith('ar') ? `\u2068${one}\u2069` : one);

/**
 * "Paper, Purpur", with the comma of the language. In Arabic each keeps its own direction, and the list as a whole says that it runs
 * from the right: as an item of another list it has no letter of its own to tell by. Sentences follow each other without a comma.
 */
export const listed = (all: string[], locale: string, sentences = false) => {
    if (sentences) return all.join(locale.startsWith('zh') ? '' : ' ');
    if (!locale.startsWith('ar')) return all.join(locale.startsWith('zh') ? '、' : ', ');
    return all.length ? `\u2067${all.map((one) => apart(one, locale)).join('، ')}\u2069` : '';
};
