import { usePage, router } from '@inertiajs/vue3';
import { computed, watchEffect } from 'vue';
import { toast } from 'vue-sonner';
export type Role = 'admin' | 'committee' | 'coach' | 'player';
export interface FootballUser {
    id: number;
    name: string;
    username: string;
    student_key?: string | null;
    role: Role;
    must_change_password: boolean;
}
export function useFootball() {
    const page = usePage();
    const user = computed(
        () => (page.props.auth as { user: FootballUser | null })?.user ?? null,
    );
    const locale = computed(() => (page.props.locale === 'my' ? 'my' : 'en'));
    const theme = computed(() =>
        page.props.theme === 'dark' ? 'dark' : 'light',
    );
    watchEffect(() => {
        document.documentElement.lang = locale.value;
        document.documentElement.classList.toggle(
            'dark',
            theme.value === 'dark',
        );
    });
    const t = (key: string) =>
        (page.props.copy as Record<string, string> | undefined)?.[key] ?? key;
    const preference = (l: string, th: string) =>
        router.post(
            '/preferences',
            { locale: l, theme: th },
            { preserveScroll: true, preserveState: true },
        );
    const setLocale = () =>
        preference(locale.value === 'en' ? 'my' : 'en', theme.value);
    const setTheme = () =>
        preference(locale.value, theme.value === 'dark' ? 'light' : 'dark');
    const notify = () => {
        const msg = (page.props.flash as { message?: string } | undefined)
            ?.message;
        if (msg) toast.success(msg);
    };
    return { page, user, locale, theme, t, setLocale, setTheme, notify };
}
