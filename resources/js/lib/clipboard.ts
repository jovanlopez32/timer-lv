const legacyCopy = (text: string, doc: Document = document): boolean => {
    if (typeof document === 'undefined') {
        return false;
    }

    const textarea = doc.createElement('textarea');
    textarea.value = text;
    textarea.setAttribute('readonly', '');
    textarea.style.position = 'fixed';
    textarea.style.top = '-1000px';
    textarea.style.opacity = '0';
    doc.body.appendChild(textarea);
    textarea.select();

    // Focus-trapped overlays (reka-ui dialogs) pull focus back inside the
    // dialog right after select(), so the default copy write finds no
    // selection and silently leaves the clipboard untouched while
    // execCommand still reports success. Feed the text through the copy
    // event instead: its data is written no matter who owns the focus.
    let handled = false;

    const onCopy = (event: ClipboardEvent): void => {
        if (!event.clipboardData) {
            return;
        }

        event.clipboardData.setData('text/plain', text);
        event.preventDefault();
        handled = true;
    };

    doc.addEventListener('copy', onCopy);

    let copied = false;

    try {
        copied = doc.execCommand('copy');
    } catch {
        copied = false;
    }

    doc.removeEventListener('copy', onCopy);
    doc.body.removeChild(textarea);

    return handled || copied;
};

/**
 * navigator.clipboard is unavailable outside a secure context (plain http
 * deployments), so fall back to the legacy selection trick instead of failing.
 * A document can be passed in because a Picture-in-Picture window owns the
 * focus and only the focused document is allowed to write.
 */
export const copyText = async (
    text: string,
    doc?: Document,
): Promise<boolean> => {
    const view =
        doc?.defaultView ?? (typeof window === 'undefined' ? null : window);

    try {
        if (view?.navigator.clipboard?.writeText) {
            await view.navigator.clipboard.writeText(text);

            return true;
        }
    } catch {
        // Permission or insecure-context error: try the legacy path below.
    }

    return legacyCopy(text, doc);
};

/**
 * Puts plain text and HTML on the clipboard at once so pasting into a document
 * keeps the original numbered list formatting.
 */
export const copyRichText = async (
    plain: string,
    html: string,
    doc?: Document,
): Promise<boolean> => {
    const view =
        doc?.defaultView ?? (typeof window === 'undefined' ? null : window);
    const ClipboardItemClass =
        view?.ClipboardItem ??
        (typeof ClipboardItem === 'undefined' ? undefined : ClipboardItem);

    try {
        if (view?.navigator.clipboard?.write && ClipboardItemClass) {
            await view.navigator.clipboard.write([
                new ClipboardItemClass({
                    'text/plain': new Blob([plain], { type: 'text/plain' }),
                    'text/html': new Blob([html], { type: 'text/html' }),
                }),
            ]);

            return true;
        }
    } catch {
        // Rich clipboard writes are blocked in some browsers; fall back.
    }

    return copyText(plain, doc);
};
