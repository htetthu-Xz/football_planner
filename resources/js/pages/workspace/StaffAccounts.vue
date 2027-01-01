<script setup lang="ts">
import { temporaryPassword } from '@/lib/temporaryPassword';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import { toast } from 'vue-sonner';
import {
    Users,
    UserRound,
    Plus,
    MoreHorizontal,
    Search,
    Pencil,
    KeyRound,
    CircleX,
    CircleCheck,
} from '@lucide/vue';
import WorkspaceLayout from '@/components/football/WorkspaceLayout.vue';
import PasswordField from '@/components/football/PasswordField.vue';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogTitle,
    DialogDescription,
    DialogHeader,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuTrigger,
    DropdownMenuContent,
    DropdownMenuItem,
} from '@/components/ui/dropdown-menu';
import { useFootball } from '@/composables/useFootball';
type Staff = {
    id: number;
    name: string;
    username: string;
    role: 'committee' | 'coach';
    is_active: boolean;
    must_change_password: boolean;
    season_id: number | null;
    season_name: string | null;
    archived: boolean;
};
type Pagination = {
    data: Staff[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    prev_page_url: string | null;
    next_page_url: string | null;
};
const props = defineProps<{
    staff: Pagination;
    summary: { active: number; inactive: number; archived: number };
    seasons: { id: number; name: string; status: string }[];
    managedRole: 'committee' | 'coach';
    filters: { q?: string; status?: string; season?: number };
}>();
const { t } = useFootball();
const isCoach = computed(() => props.managedRole === 'coach');
const basePath = computed(() => isCoach.value ? '/committee/coaches' : '/admin/committee-members');
const section = computed(() => isCoach.value ? 'coach_accounts' : 'committee_members');
const addLabel = computed(() => t(isCoach.value ? 'add_coach' : 'add_member'));
const addTitle = computed(() => t(isCoach.value ? 'add_coach' : 'add_committee_member'));
const createIntro = computed(() => t(isCoach.value ? 'coach_academic_intro' : 'create_committee_member_intro'));
const search = ref(props.filters.q ?? '');
const statusFilter = ref(props.filters.status ?? '');
const seasonFilter = ref(props.filters.season ?? '');
const eligibleSeasons = computed(() => props.seasons.filter(s => s.status === 'registration'));
const canCreate = computed(() => !isCoach.value || eligibleSeasons.value.length > 0);
function filter() {
    router.get(
        basePath.value,
        { q: search.value, status: statusFilter.value, season: isCoach.value ? seasonFilter.value : '' },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}
function clearFilters() {
    search.value = '';
    statusFilter.value = '';
    seasonFilter.value = '';
    filter();
}
const modal = ref<'create' | 'edit' | 'reset' | 'status' | 'view' | 'credential' | null>(
    null,
);
const selected = ref<Staff | null>(null);
const credential = ref('');
const credentialAction = ref<'create'|'reset'>('create');
const credentialUser = ref<{name:string; username:string; role:string}|null>(null);
const form = useForm({ name: '', username: '', password: '', season_id: '' as string | number, general: '' });
const statusForm = useForm({ is_active: true, general: '' });
const busy = computed(() => form.processing || statusForm.processing);
const title = computed(() =>
    modal.value === 'view' ? t('coach_record') : modal.value === 'create'
        ? addTitle.value
        : modal.value === 'edit'
          ? t('edit_account')
          : modal.value === 'reset'
            ? t('reset_password')
            : modal.value === 'credential'
              ? t(credentialAction.value === 'create' ? 'account_created_title' : 'credential_created')
              : selected.value?.is_active
                ? t('confirm_deactivate')
                : t('confirm_reactivate'),
);
function open(kind: 'create' | 'edit' | 'reset' | 'status' | 'view', staff?: Staff) {
    if ((kind === 'create' && !canCreate.value) || (staff?.archived && kind !== 'view')) return;
    selected.value = staff ?? null;
    credential.value = '';
    credentialUser.value = null;
    form.clearErrors();
    statusForm.clearErrors();
    form.name = staff?.name ?? '';
    form.username = staff?.username ?? '';
    form.password = '';
    form.season_id = staff?.season_id ?? (eligibleSeasons.value.length === 1 ? eligibleSeasons.value[0].id : '');
    statusForm.is_active = !staff?.is_active;
    modal.value = kind;
}
function close() {
    if (busy.value) return;
    credential.value = '';
    credentialUser.value = null;
    form.reset();
    form.clearErrors();
    statusForm.clearErrors();
    selected.value = null;
    modal.value = null;
}
function generate() {
    form.password = temporaryPassword();
    form.clearErrors('password');
}
function submit() {
    const temp = form.password;
    const account = { name: form.name, username: form.username.trim().toLowerCase(), role: props.managedRole };
    if (modal.value === 'status' && selected.value) {
        statusForm.patch(basePath.value + '/' + selected.value.id + '/status', {
            preserveScroll: true,
            onSuccess: () => {
                modal.value = null;
                selected.value = null;
            },
        });
    } else if (modal.value === 'create') {
        form.post(basePath.value, {
            preserveScroll: true,
            onSuccess: () => {
                credential.value = temp;
                credentialAction.value = 'create';
                search.value = '';
                statusFilter.value = '';
                credentialUser.value = account;
                form.reset();
                modal.value = 'credential';
            },
            onError: () => form.reset('password'),
        });
    } else if (modal.value === 'edit' && selected.value) {
        form.transform((d) => ({
            name: d.name,
            username: d.username,
        })).patch(basePath.value + '/' + selected.value.id, {
            preserveScroll: true,
            onSuccess: () => {
                modal.value = null;
                selected.value = null;
                form.reset();
            },
            onFinish: () => form.transform((d) => d),
        });
    } else if (modal.value === 'reset' && selected.value) {
        form.transform((d) => ({ password: d.password })).put(
            basePath.value + '/' + selected.value.id + '/password',
            {
                preserveScroll: true,
                onSuccess: () => {
                    credential.value = temp;
                    credentialAction.value = 'reset';
                    credentialUser.value = {name: selected.value!.name, username: selected.value!.username, role: selected.value!.role};
                    form.reset();
                    modal.value = 'credential';
                },
                onError: () => form.reset('password'),
                onFinish: () => form.transform((d) => d),
            },
        );
    }
}
async function copy(value: string) {
    try {
        await navigator.clipboard.writeText(value);
        toast.success(t('copied'));
    } catch {
        toast.error(t('error'));
    }
}
</script>
<template>
    <Head :title="t(section)" />
    <WorkspaceLayout :section="section">
        <div class="fp-page-head">
            <div>
                <h1>{{ t(section) }}</h1>
            </div>
            <Button class="fp-primary" :disabled="!canCreate" @click="open('create')"
                ><Plus :size="22" />{{ addLabel }}</Button
            >
        </div>
        <div v-if="!canCreate" class="fp-alert">{{ t('select_active_season') }}</div>
        <div v-if="!isCoach" class="fp-staff-summary">
            <div>
                <Users :size="23" /><span>{{ t('active') }}</span
                ><strong>{{ summary.active }}</strong>
            </div>
            <div>
                <Users :size="23" /><span>{{ t('inactive') }}</span
                ><strong>{{ summary.inactive }}</strong>
            </div>
            <div v-if="isCoach"><Users :size="23"/><span>{{ t('archived_account') }}</span><strong>{{ summary.archived }}</strong></div>
        </div>
        <form class="fp-filters" :class="{ 'fp-coach-filters': isCoach }" @submit.prevent="filter">
            <div class="fp-search">
                <Search :size="19" /><Input
                    v-model="search"
                    type="search"
                    :placeholder="t('search')"
                    :aria-label="t('search')"
                    class="fp-input"
                /><button
                    type="submit"
                    class="fp-outline small"
                    :aria-label="t('search')"
                >
                    <Search :size="17" />
                </button>
            </div>
            <select
                class="fp-input"
                v-model="statusFilter"
                @change="filter"
                :aria-label="t('status')"
            >
                <option value="">{{ t('all_statuses') }}</option>
                <option value="active">{{ t('active') }}</option>
                <option value="inactive">{{ t('inactive') }}</option>
                <option v-if="isCoach" value="archived">{{ t('archived_account') }}</option>
            </select>
            <select v-if="isCoach" v-model="seasonFilter" @change="filter" class="fp-input fp-season-filter" :aria-label="t('account_season')"><option value="">{{ t('all_seasons') }}</option><option v-for="season in seasons" :key="season.id" :value="season.id">{{ season.name }}</option></select>
            <button
                v-if="search || statusFilter || seasonFilter"
                type="button"
                class="fp-outline small"
                @click="clearFilters"
            >
                {{ t('reset_filters') }}
            </button>
        </form>
        <div class="fp-table-wrap"><div v-if="isCoach" class="fp-coach-table-head"><h2>{{ t('coach_record_list') }}</h2><span class="fp-badge inactive">{{ staff.total }} {{ t('coach_plural') }}</span></div>
            <table v-if="staff.data.length" class="fp-table fp-account-table">
                <thead>
                    <tr>
                        <th>{{ t('name_username') }}</th>
                        <th v-if="isCoach">{{ t('account_season') }}</th><th>{{ t('status') }}</th>
                        <th v-if="!isCoach">{{ t('account_setup') }}</th>
                        <th class="actions">{{ t('actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="person in staff.data" :key="person.id">
                        <td>
                            <div class="fp-person">
                                <span class="fp-avatar"
                                    ><UserRound :size="19"
                                /></span>
                                <div>
                                    <strong>{{ person.name }}</strong
                                    ><small>{{ person.username }}</small>
                                </div>
                            </div>
                        </td>
                        <td v-if="isCoach">{{ person.season_name }}</td>
                        <td>
                            <span
                                class="fp-badge"
                                :class="
                                    person.is_active ? 'positive' : 'inactive'
                                "
                                >{{
                                    t(person.archived ? 'archived_account' : person.is_active ? 'active' : 'inactive')
                                }}</span
                            >
                        </td>
                        <td v-if="!isCoach">
                            <span
                                class="fp-badge"
                                :class="
                                    person.archived ? 'inactive' : person.must_change_password
                                        ? 'warning'
                                        : 'positive'
                                "
                                >{{
                                    t(
                                        person.archived ? 'archived_readonly' : person.must_change_password
                                            ? 'password_change_required'
                                            : 'password_set',
                                    )
                                }}</span
                            >
                        </td>
                        <td class="actions">
                            <button v-if="person.archived" type="button" class="fp-outline small" @click="open('view', person)">{{ t('view_record') }}</button><DropdownMenu v-else
                                ><DropdownMenuTrigger as-child
                                    ><button
                                        type="button"
                                        class="fp-outline" :class="isCoach ? 'small' : 'icon-button'"
                                        :aria-label="
                                            t('actions') + ' ' + person.name
                                        "
                                    >
                                        <span v-if="isCoach">{{ t('manage_account') }} ▾</span><MoreHorizontal v-else :size="19" /></button
                                ></DropdownMenuTrigger>
                                <DropdownMenuContent
                                    align="end"
                                    class="min-w-48"
                                >
                                    <DropdownMenuItem
                                        @select="open('edit', person)"
                                        ><Pencil />{{
                                            t('edit_account')
                                        }}</DropdownMenuItem
                                    >
                                    <DropdownMenuItem
                                        @select="open('reset', person)"
                                        ><KeyRound />{{
                                            t('reset_password')
                                        }}</DropdownMenuItem
                                    >
                                    <DropdownMenuItem
                                        :variant="
                                            person.is_active
                                                ? 'destructive'
                                                : 'default'
                                        "
                                        @select="open('status', person)"
                                        ><CircleX
                                            v-if="person.is_active"
                                        /><CircleCheck v-else />{{
                                            t(
                                                person.is_active
                                                    ? 'deactivate'
                                                    : 'reactivate',
                                            )
                                        }}</DropdownMenuItem
                                    >
                                </DropdownMenuContent></DropdownMenu
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
            <div v-else class="fp-empty">
                <Users :size="40" />
                <h3>{{ t('no_accounts') }}</h3>
                <p>{{ t('no_accounts_hint') }}</p>
                <Button
                    v-if="!search && !statusFilter && !seasonFilter && canCreate"
                    class="fp-primary"
                    @click="open('create')"
                    ><Plus :size="16" />{{ addLabel }}</Button
                >
            </div>
        </div>
        <div v-if="staff.total" class="fp-pagination">
            <span
                >{{ t('showing') }} {{ staff.from || 0 }}–{{ staff.to || 0 }}
                {{ t('of') }} {{ staff.total }}</span
            >
            <div v-if="staff.last_page > 1">
                <Link
                    v-if="staff.prev_page_url"
                    :href="staff.prev_page_url"
                    class="fp-outline small"
                    preserve-scroll
                    >{{ t('previous') }}</Link
                ><button v-else class="fp-outline small" disabled>
                    {{ t('previous') }}</button
                ><span class="fp-page-number">{{ staff.current_page }}</span
                ><Link
                    v-if="staff.next_page_url"
                    :href="staff.next_page_url"
                    class="fp-outline small"
                    preserve-scroll
                    >{{ t('next') }}</Link
                ><button v-else class="fp-outline small" disabled>
                    {{ t('next') }}
                </button>
            </div>
        </div>
        <Dialog
            :open="modal !== null"
            @update:open="
                (value) => {
                    if (!value) close();
                }
            "
        >
            <DialogContent
                :show-close-button="isCoach && modal === 'create'"
                class="fp-modal fp-staff-modal" :class="{ 'fp-coach-create': isCoach && modal === 'create' }" @escape-key-down="busy && $event.preventDefault()" @interact-outside="busy && $event.preventDefault()"
            >
                <DialogHeader class="fp-staff-modal-head"
                    ><DialogTitle>{{ title }}</DialogTitle
                    ><DialogDescription v-if="modal === 'create'">{{
                        createIntro
                    }}</DialogDescription
                    ><DialogDescription
                        v-else-if="
                            modal === 'edit' ||
                            modal === 'reset' ||
                            modal === 'status'
                        "
                        >{{ selected?.name }} · {{ selected?.username }} ·
                        {{ t(selected?.role ?? 'coach') }}</DialogDescription
                    ><DialogDescription v-else-if="modal === 'view'">{{ t('archived_readonly') }}</DialogDescription><DialogDescription v-else>{{
                        t('credentials_title')
                    }}</DialogDescription></DialogHeader
                >
                <template v-if="modal === 'view' && selected"><div class="fp-staff-modal-body"><div class="fp-person"><span class="fp-avatar large"><UserRound :size="23"/></span><div><strong>{{ selected.name }}</strong><small>{{ selected.username }}</small></div></div><div class="fp-field"><label>{{ t('account_season') }}</label><strong>{{ selected.season_name }}</strong></div><div class="fp-alert">{{ t('archived_account_readonly') }}</div></div><div class="fp-modal-actions"><Button class="fp-primary" @click="close">{{ t('close') }}</Button></div></template>
                <template v-else-if="modal === 'credential'">
                    <div class="fp-staff-modal-body fp-credential-body">
                        <div class="fp-person" v-if="credentialUser">
                            <span class="fp-avatar large"><UserRound :size="23"/></span>
                            <div><strong>{{ credentialUser.name }}</strong><small>{{ credentialUser.username }} · {{ t(credentialUser.role) }}</small></div>
                        </div>
                        <div class="fp-alert">{{ t('credentials_private_once') }}</div>
                        <div class="fp-field"><label>{{ t('username') }}</label>
                            <div class="fp-credential"><code>{{ credentialUser?.username }}</code><button class="fp-outline small" type="button" @click="copy(credentialUser?.username ?? '')">{{ t('copy_username') }}</button></div>
                        </div>
                        <div class="fp-field"><label>{{ t('temporary_password') }}</label>
                            <div class="fp-credential"><code>{{ credential }}</code><button class="fp-outline small" type="button" @click="copy(credential)">{{ t('copy_password') }}</button></div>
                        </div>
                        <p class="fp-help">{{ t('temp_help') }}</p>
                    </div>
                    <div class="fp-modal-actions"><Button class="fp-primary" @click="close">{{ t('close') }}</Button></div>
                </template>
                <form v-else class="fp-form compact fp-staff-form" @submit.prevent="submit" novalidate>
                    <div class="fp-staff-modal-body fp-form compact">
                    <p v-if="form.errors.general || statusForm.errors.general" class="fp-error" role="alert">{{ form.errors.general || statusForm.errors.general }}</p>
                    <template v-if="modal === 'create' || modal === 'edit'">
                        <div v-if="isCoach" class="fp-field fp-coach-season"><label for="coach_season">{{ t('account_season') }}</label><select v-if="modal === 'create'" id="coach_season" class="fp-input" v-model="form.season_id" @change="form.clearErrors('season_id')"><option value="">{{ t('select_active_season') }}</option><option v-for="season in eligibleSeasons" :key="season.id" :value="season.id">{{ season.name }}</option></select><p v-else class="fp-help">{{ selected?.season_name }}</p><p v-if="form.errors.season_id" class="fp-error" role="alert">{{ form.errors.season_id }}</p><p v-if="modal === 'edit'" class="fp-help">{{ t('coach_season_hint') }}</p></div>
                        <div class="fp-field">
                            <label for="staff_name">{{ t('staff_full_name') }}</label
                            ><Input
                                id="staff_name"
                                v-model="form.name"
                                @update:model-value="form.clearErrors('name')"
                                class="fp-input"
                                required
                                :aria-invalid="!!form.errors.name"
                            />
                            <p
                                v-if="form.errors.name"
                                class="fp-error"
                                role="alert"
                            >
                                {{ form.errors.name }}
                            </p>
                        </div>
                        <div class="fp-field">
                            <label for="staff_username">{{ t('username') }}</label
                            ><Input
                                id="staff_username"
                                v-model="form.username"
                                @update:model-value="form.clearErrors('username')"
                                type="text"
                                class="fp-input"
                                required
                                :aria-invalid="!!form.errors.username"
                            />
                            <p
                                v-if="form.errors.username"
                                class="fp-error"
                                role="alert"
                            >
                                {{ form.errors.username }}
                            </p>
                            <p v-else class="fp-help">{{ t('username_help') }}</p>
                        </div>
                    <div v-if="modal === 'edit'" class="fp-alert">{{ t('password_unchanged') }}</div>
                    </template>
                    <template v-if="modal === 'create' || modal === 'reset'">
                        <p v-if="modal === 'reset'" class="fp-alert warn">
                            {{ t('password_reset_warning') }}
                        </p>
                        <div class="fp-coach-password-row"><div class="fp-generate">
                            <button
                                type="button"
                                class="fp-outline small"
                                @click="generate"
                            >
                                {{ t('generate_password') }}
                            </button>
                        </div>
                        <PasswordField
                            id="staff_password"
                            :label="t('temporary_password')"
                            v-model="form.password"
                            @update:model-value="form.clearErrors('password')"
                            :error="form.errors.password"
                        /></div>
                        <p class="fp-help">{{ t('password_policy') }}</p>
                        <div v-if="modal === 'create'" class="fp-alert">{{ isCoach ? t('coach_season_hint') + ' ' : '' }}{{ t('temp_help') }}</div>
                    </template>
                    <p
                        v-if="modal === 'status'"
                        class="fp-alert"
                        :class="selected?.is_active ? 'warn' : ''"
                    >
                        {{
                            t(
                                selected?.is_active
                                    ? 'deactivate_warning'
                                    : 'reactivate_warning',
                            )
                        }}
                    </p>
                    </div>
                    <div class="fp-modal-actions">
                        <button
                            type="button"
                            class="fp-outline"
                            @click="close"
                            :disabled="busy"
                        >
                            {{ t('cancel') }}</button
                        ><Button
                            type="submit"
                            class="fp-primary"
                            :class="
                                modal === 'status' && selected?.is_active
                                    ? 'danger'
                                    : ''
                            "
                            :disabled="busy"
                            >{{
                                busy
                                    ? t('processing')
                                    : modal === 'edit'
                                      ? t('save')
                                      : modal === 'status'
                                        ? t(
                                              selected?.is_active
                                                  ? 'deactivate'
                                                  : 'reactivate',
                                          )
                                        : modal === 'create'
                                          ? t(isCoach ? 'create_coach_account' : 'create_account')
                                          : title
                            }}</Button
                        >
                    </div>
                </form>
            </DialogContent></Dialog
        >
    </WorkspaceLayout>
</template>






