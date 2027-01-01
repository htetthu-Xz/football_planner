import { createInertiaApp, router } from '@inertiajs/vue3';
import { useNoticeCenter, type Realtime } from '@/composables/useNoticeCenter';
const notices=useNoticeCenter();

const apply = (props: Record<string, unknown>) => {
    const theme = props.theme === 'dark' ? 'dark' : 'light';
    document.documentElement.classList.toggle('dark', theme === 'dark');
    document.documentElement.lang = props.locale === 'my' ? 'my' : 'en';
    const user=(props.auth as {user?:{id:number;must_change_password?:boolean}|null}|undefined)?.user;
    if(user && !user.must_change_password)notices.start(user.id,(props.realtime as Realtime|null)??null);
    else notices.stop();
};
void createInertiaApp({
    title: (title) => (title ? title + ' | UCSH Football' : 'UCSH Football'),
    progress: { color: '#16754C', showSpinner: false },
});
router.on('navigate', (event) => apply(event.detail.page.props));
router.on('success', (event) => apply(event.detail.page.props));
