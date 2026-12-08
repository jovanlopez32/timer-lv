import { onMounted, onScopeDispose, ref, shallowRef } from 'vue';

type RequestWindowOptions = {
    width?: number;
    height?: number;
    disallowReturnToOpener?: boolean;
    preferInitialWindowPlacement?: boolean;
};

type DocumentPictureInPicture = {
    requestWindow: (options?: RequestWindowOptions) => Promise<Window>;
    window: Window | null;
};

declare global {
    interface Window {
        documentPictureInPicture?: DocumentPictureInPicture;
    }
}

export function usePictureInPictureWindow() {
    // Resolved after mount: the server render has no `window`, and detecting it
    // during setup would make the hydration markup differ from the client's.
    const isSupported = ref(false);

    const isOpen = ref(false);
    const pipBody = shallowRef<HTMLElement | null>(null);
    const pipWindow = shallowRef<Window | null>(null);

    onMounted(() => {
        isSupported.value =
            typeof window !== 'undefined' &&
            'documentPictureInPicture' in window;
    });

    // The PiP window is a separate document, so Tailwind utility rules and
    // CSS variables from the parent must be cloned into it manually.
    const copyStyles = (target: Window) => {
        for (const sheet of Array.from(document.styleSheets)) {
            try {
                const cssText = Array.from(sheet.cssRules)
                    .map((rule) => rule.cssText)
                    .join('\n');
                const style = target.document.createElement('style');
                style.textContent = cssText;
                target.document.head.appendChild(style);
            } catch {
                if (!sheet.href) {
                    continue;
                }

                const link = target.document.createElement('link');
                link.rel = 'stylesheet';
                link.type = sheet.type;
                link.media = sheet.media.mediaText;
                link.href = sheet.href;
                target.document.head.appendChild(link);
            }
        }
    };

    const handleClose = () => {
        pipWindow.value = null;
        pipBody.value = null;
        isOpen.value = false;
    };

    const close = () => {
        if (pipWindow.value) {
            pipWindow.value.close();
        }

        handleClose();
    };

    const open = async (
        options: RequestWindowOptions = {},
    ): Promise<boolean> => {
        if (!isSupported.value || isOpen.value) {
            return false;
        }

        let target: Window;

        try {
            target = await window.documentPictureInPicture!.requestWindow({
                width: 380,
                height: 340,
                ...options,
            });
        } catch {
            // Chrome refuses while another PiP window is opening, so the
            // caller keeps its in-page fallback instead of an unhandled error.
            return false;
        }

        copyStyles(target);

        if (document.documentElement.classList.contains('dark')) {
            target.document.documentElement.classList.add('dark');
        }

        target.document.body.classList.add(
            'bg-background',
            'text-foreground',
            'antialiased',
        );

        target.addEventListener('pagehide', handleClose);

        pipWindow.value = target;
        pipBody.value = target.document.body;
        isOpen.value = true;

        return true;
    };

    onScopeDispose(() => {
        close();
    });

    return {
        isSupported,
        isOpen,
        pipBody,
        pipWindow,
        open,
        close,
    };
}
