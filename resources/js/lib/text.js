/**
 * Texts from the page's language file, with :name replacements and plural
 * forms chosen by the language's own rules.
 */

/**
 * @param {object} copy The 'ui' part of the language file.
 * @param {string} locale
 * @param {boolean} rtl Whether the language is written right to left. Names
 *     put into its texts are then isolated, so a left-to-right name such
 *     as "posts.view" keeps its place and its punctuation.
 */
export function createText(copy, locale, rtl = false) {
    const numbers = safe(() => new Intl.NumberFormat(locale), new Intl.NumberFormat('en'));
    const plurals = safe(() => new Intl.PluralRules(locale), new Intl.PluralRules('en'));

    const number = (value) => numbers.format(value);

    const fill = (text, replacements) => {
        let result = text;

        for (const [name, value] of Object.entries(replacements)) {
            const text = typeof value === 'number' ? number(value) : String(value);

            result = result.replaceAll(`:${name}`, rtl && typeof value !== 'number' ? `\u2068${text}\u2069` : text);
        }

        return result;
    };

    /**
     * @param {string} key Dotted key, such as 'matrix.cell.on'.
     * @param {Record<string, string|number>} replacements
     */
    const t = (key, replacements = {}) => {
        const value = key.split('.').reduce((node, part) => (node && typeof node === 'object' ? node[part] : undefined), copy);

        return fill(typeof value === 'string' ? value : key, replacements);
    };

    /**
     * A text with a count, such as ':count people'.
     *
     * @param {string} key
     * @param {number} count
     * @param {Record<string, string|number>} replacements
     */
    const tc = (key, count, replacements = {}) => {
        const forms = key.split('.').reduce((node, part) => (node && typeof node === 'object' ? node[part] : undefined), copy);

        if (!forms || typeof forms !== 'object') {
            return t(key, { count, ...replacements });
        }

        const text = forms[plurals.select(count)] ?? forms.other ?? Object.values(forms)[0] ?? key;

        return fill(String(text), { count, ...replacements });
    };

    return { t, tc, number };
}

function safe(make, fallback) {
    try {
        return make();
    } catch {
        return fallback;
    }
}
