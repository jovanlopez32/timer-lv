import type { ComputedRef, Ref } from 'vue';
import { computed, onMounted, ref } from 'vue';
import type { Appearance, ResolvedAppearance } from '@/types';

export type { Appearance, ResolvedAppearance };

export type UseAppearanceReturn = {
    appearance: Ref<Appearance>;
    resolvedAppearance: ComputedRef<ResolvedAppearance>;
    updateAppearance: (value: Appearance, event?: MouseEvent) => void;
};

type ThemeOrigin = { x: number; y: number };

const prefersReducedMotion = (): boolean =>
    typeof window !== 'undefined' &&
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

export function updateTheme(value: Appearance, origin?: ThemeOrigin): void {
    if (typeof window === 'undefined') {
        return;
    }

    const apply = () => {
        if (value === 'system') {
            const mediaQueryList = window.matchMedia(
                '(prefers-color-scheme: dark)',
            );
            const systemTheme = mediaQueryList.matches ? 'dark' : 'light';

            document.documentElement.classList.toggle(
                'dark',
                systemTheme === 'dark',
            );
        } else {
            document.documentElement.classList.toggle('dark', value === 'dark');
        }
    };

    // First load, system changes and reduced-motion users swap instantly.
    if (!origin || !document.startViewTransition || prefersReducedMotion()) {
        apply();

        return;
    }

    // Animate-ui style reveal: the new theme wipes in as a circle growing
    // from the toggle that was clicked.
    const endRadius = Math.hypot(
        Math.max(origin.x, window.innerWidth - origin.x),
        Math.max(origin.y, window.innerHeight - origin.y),
    );

    const transition = document.startViewTransition(apply);

    transition.ready.then(() => {
        document.documentElement.animate(
            {
                clipPath: [
                    `circle(0px at ${origin.x}px ${origin.y}px)`,
                    `circle(${endRadius}px at ${origin.x}px ${origin.y}px)`,
                ],
            },
            {
                duration: 550,
                easing: 'ease-in-out',
                pseudoElement: '::view-transition-new(root)',
            },
        );
    });
}

const setCookie = (name: string, value: string, days = 365) => {
    if (typeof document === 'undefined') {
        return;
    }

    const maxAge = days * 24 * 60 * 60;

    document.cookie = `${name}=${value};path=/;max-age=${maxAge};SameSite=Lax`;
};

const mediaQuery = () => {
    if (typeof window === 'undefined') {
        return null;
    }

    return window.matchMedia('(prefers-color-scheme: dark)');
};

const getStoredAppearance = () => {
    if (typeof window === 'undefined') {
        return null;
    }

    return localStorage.getItem('appearance') as Appearance | null;
};

const prefersDark = (): boolean => {
    if (typeof window === 'undefined') {
        return false;
    }

    return window.matchMedia('(prefers-color-scheme: dark)').matches;
};

const handleSystemThemeChange = () => {
    const currentAppearance = getStoredAppearance();

    updateTheme(currentAppearance || 'system');
};

export function initializeTheme(): void {
    if (typeof window === 'undefined') {
        return;
    }

    // Initialize theme from saved preference or default to system...
    const savedAppearance = getStoredAppearance();
    updateTheme(savedAppearance || 'system');

    // Set up system theme change listener...
    mediaQuery()?.addEventListener('change', handleSystemThemeChange);
}

const appearance = ref<Appearance>('system');

export function useAppearance(): UseAppearanceReturn {
    onMounted(() => {
        const savedAppearance = localStorage.getItem(
            'appearance',
        ) as Appearance | null;

        if (savedAppearance) {
            appearance.value = savedAppearance;
        }
    });

    const resolvedAppearance = computed<ResolvedAppearance>(() => {
        if (appearance.value === 'system') {
            return prefersDark() ? 'dark' : 'light';
        }

        return appearance.value;
    });

    function updateAppearance(value: Appearance, event?: MouseEvent) {
        appearance.value = value;

        // Store in localStorage for client-side persistence...
        localStorage.setItem('appearance', value);

        // Store in cookie for SSR...
        setCookie('appearance', value);

        // A click position turns the swap into the circular reveal.
        updateTheme(
            value,
            event ? { x: event.clientX, y: event.clientY } : undefined,
        );
    }

    return {
        appearance,
        resolvedAppearance,
        updateAppearance,
    };
}
