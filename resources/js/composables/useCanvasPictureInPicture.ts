import { onMounted, onScopeDispose, ref } from 'vue';

export type CanvasPipSize = { width: number; height: number };

export type CanvasPipDraw = (
    ctx: CanvasRenderingContext2D,
    size: CanvasPipSize,
) => void;

type UseCanvasPictureInPictureOptions = {
    width?: number;
    height?: number;
    /** How often the canvas is repainted while the window is open. */
    redrawMs?: number;
    /** Canvas frames per second pushed into the floating window's video. */
    fps?: number;
};

/**
 * Fallback floating window for sites served over plain http: the Document
 * Picture-in-Picture API only exists in secure contexts, but the media-element
 * one does not. The caller paints its UI into a canvas and this composable
 * floats the canvas' captured video stream in a small always-on-top window.
 */
export function useCanvasPictureInPicture(
    draw: CanvasPipDraw,
    {
        width = 420,
        height = 300,
        redrawMs = 250,
        fps = 4,
    }: UseCanvasPictureInPictureOptions = {},
) {
    // Resolved after mount to match usePictureInPictureWindow: the server
    // render has no `window`, and detecting during setup would make the
    // hydration markup differ from the client's.
    const isSupported = ref(false);

    const isOpen = ref(false);

    let canvas: HTMLCanvasElement | null = null;
    let video: HTMLVideoElement | null = null;
    let redrawId: number | null = null;

    onMounted(() => {
        isSupported.value =
            typeof document !== 'undefined' &&
            document.pictureInPictureEnabled === true &&
            typeof HTMLVideoElement !== 'undefined' &&
            'requestPictureInPicture' in HTMLVideoElement.prototype;
    });

    const paint = () => {
        if (!canvas) {
            return;
        }

        const ctx = canvas.getContext('2d');

        if (ctx) {
            draw(ctx, { width: canvas.width, height: canvas.height });
        }
    };

    // The floating window's native pause control would freeze the canvas
    // stream, and a mirrored timer has nothing to pause, so keep it playing.
    const resume = () => {
        void video?.play().catch(() => undefined);
    };

    const teardown = () => {
        if (redrawId !== null) {
            window.clearInterval(redrawId);
            redrawId = null;
        }

        if (video) {
            video.removeEventListener('pause', resume);
            video.removeEventListener('leavepictureinpicture', teardown);
            video.srcObject = null;
            video.remove();
            video = null;
        }

        canvas = null;
        isOpen.value = false;
    };

    const open = async (): Promise<boolean> => {
        if (!isSupported.value || isOpen.value) {
            return false;
        }

        const canvasEl = document.createElement('canvas');
        canvasEl.width = width;
        canvasEl.height = height;
        canvas = canvasEl;
        // Paint one frame before the stream starts so the floating window
        // never opens on a black canvas.
        paint();

        const videoEl = document.createElement('video');
        videoEl.muted = true;
        videoEl.playsInline = true;
        // The element must stay in the DOM to keep PiP alive, but it only
        // feeds the floating window, so park it outside the layout.
        videoEl.style.position = 'fixed';
        videoEl.style.width = '1px';
        videoEl.style.height = '1px';
        videoEl.style.opacity = '0';
        videoEl.style.pointerEvents = 'none';
        video = videoEl;

        videoEl.addEventListener('pause', resume);
        videoEl.addEventListener('leavepictureinpicture', teardown);

        try {
            videoEl.srcObject = canvasEl.captureStream(fps);
            document.body.appendChild(videoEl);
            await videoEl.play();
            await videoEl.requestPictureInPicture();
        } catch {
            teardown();

            return false;
        }

        redrawId = window.setInterval(paint, redrawMs);
        isOpen.value = true;

        return true;
    };

    const close = () => {
        if (document.pictureInPictureElement) {
            document.exitPictureInPicture().catch(() => undefined);
        }

        teardown();
    };

    onScopeDispose(() => {
        close();
    });

    return {
        isSupported,
        isOpen,
        open,
        close,
    };
}
