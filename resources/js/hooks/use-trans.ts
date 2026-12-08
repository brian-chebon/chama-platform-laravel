import { usePage } from '@inertiajs/react';

export type Translate = (
    key: string,
    replace?: Record<string, string | number>,
) => string;

/**
 * Translates an English source string into the page's language (SPEC §16). The server shares the strings for the
 * current language (lang/sw.json); a missing one falls back to the English text, even when the key names a built-in
 * property such as `flat` or `constructor`. `:name` placeholders are replaced,
 * longest name first, so `:member` never eats the start of `:member_no`.
 */
export function translate(
    translations: Record<string, string> | undefined,
    key: string,
    replace: Record<string, string | number> = {},
): string {
    // Only the table's own string entries: an English page gets an empty table, which PHP sends as `[]`, and
    // `[]['flat']` is Array.prototype.flat.
    const found =
        translations && Object.hasOwn(translations, key)
            ? translations[key]
            : undefined;
    let text = typeof found === 'string' ? found : key;

    for (const name of Object.keys(replace).sort(
        (a, b) => b.length - a.length,
    )) {
        text = text.replaceAll(`:${name}`, String(replace[name]));
    }

    return text;
}

export function useTrans(): Translate {
    const { translations } = usePage().props;

    return (key, replace) => translate(translations, key, replace);
}
