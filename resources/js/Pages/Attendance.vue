<script setup lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';
import MainContainer from '@/packages/ui/src/MainContainer.vue';
import PageTitle from '@/Components/Common/PageTitle.vue';
import LoadingSpinner from '@/packages/ui/src/LoadingSpinner.vue';
import DialogModal from '@/packages/ui/src/DialogModal.vue';
import PrimaryButton from '@/packages/ui/src/Buttons/PrimaryButton.vue';
import SecondaryButton from '@/packages/ui/src/Buttons/SecondaryButton.vue';
import { Field, FieldLabel } from '@/packages/ui/src/field';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/packages/ui/src';
import TextInput from '@/packages/ui/src/Input/TextInput.vue';
import { computed, onMounted, ref, watch } from 'vue';
import { CalendarIcon, TrashIcon } from '@heroicons/vue/20/solid';
import { useMembersQuery } from '@/utils/useMembersQuery';
import { getCurrentMembershipId, getCurrentOrganizationId, getCurrentRole } from '@/utils/useUser';
import {
    ATTENDANCE_DURATION_MODE_LABELS,
    ATTENDANCE_PRESETS,
    ATTENDANCE_STATUS_LABELS,
    type Attendance,
    type AttendanceDurationMode,
    type AttendanceStatus,
} from '@/utils/attendance';
import { deleteAttendance, fetchAttendances, upsertAttendance } from '@/utils/attendanceApi';
import {
    canManageOwnAttendance,
    canUpdateAllAttendances,
    canUpdateAttendanceForRole,
} from '@/utils/attendancePermissions';
import { useQueryClient } from '@tanstack/vue-query';
import { useNotificationsStore } from '@/utils/notification';
import { getLocalizedDayJs } from '@/packages/ui/src/utils/time';

const { members } = useMembersQuery();
const { handleApiRequestNotifications } = useNotificationsStore();
const queryClient = useQueryClient();

const attendances = ref<Attendance[]>([]);
const isLoading = ref(true);
const selectedMemberId = ref<string>(getCurrentMembershipId() ?? '');
const startDate = ref(getLocalizedDayJs().subtract(6, 'day').format('YYYY-MM-DD'));
const endDate = ref(getLocalizedDayJs().format('YYYY-MM-DD'));

// reka-ui does not allow an empty string as a SelectItem value, so the
// "All members" option uses a sentinel that maps back to an empty filter.
const ALL_MEMBERS_VALUE = '__all__';
const memberFilter = computed<string>({
    get: () => selectedMemberId.value || ALL_MEMBERS_VALUE,
    set: (value) => {
        selectedMemberId.value = value === ALL_MEMBERS_VALUE ? '' : value;
    },
});

const memberById = computed(() => {
    const map = new Map<string, (typeof members.value)[number]>();
    for (const member of members.value) {
        map.set(member.id, member);
    }
    return map;
});

async function load() {
    isLoading.value = true;
    try {
        const result = await fetchAttendances({
            organization: getCurrentOrganizationId()!,
            member_id: selectedMemberId.value || undefined,
            start: startDate.value,
            end: endDate.value,
        });
        attendances.value = result.data;
    } catch {
        attendances.value = [];
    } finally {
        isLoading.value = false;
    }
}

onMounted(load);
watch([selectedMemberId, startDate, endDate], load);

const showModal = ref(false);
const saving = ref(false);
const form = ref({
    member_id: '',
    date: getLocalizedDayJs().format('YYYY-MM-DD'),
    status: 'sick' as AttendanceStatus,
    duration_mode: 'full_day' as AttendanceDurationMode,
    start_time: '08:00',
    end_time: '17:00',
    note: '',
});

function openCreate() {
    form.value = {
        member_id: selectedMemberId.value || getCurrentMembershipId() || '',
        date: getLocalizedDayJs().format('YYYY-MM-DD'),
        status: 'sick',
        duration_mode: 'full_day',
        start_time: '08:00',
        end_time: '17:00',
        note: '',
    };
    showModal.value = true;
}

function openEdit(attendance: Attendance) {
    form.value = {
        member_id: attendance.member_id,
        date: attendance.date,
        status: attendance.status,
        duration_mode: attendance.duration_mode,
        start_time: getLocalizedDayJs(attendance.start_time).format('HH:mm'),
        end_time: getLocalizedDayJs(attendance.end_time).format('HH:mm'),
        note: attendance.note ?? '',
    };
    showModal.value = true;
}

watch(
    () => form.value.duration_mode,
    (mode) => {
        if (mode !== 'manual' && ATTENDANCE_PRESETS[mode]) {
            form.value.start_time = ATTENDANCE_PRESETS[mode].start;
            form.value.end_time = ATTENDANCE_PRESETS[mode].end;
        }
    }
);

async function submit() {
    saving.value = true;
    try {
        await handleApiRequestNotifications(
            () =>
                upsertAttendance({
                    organization: getCurrentOrganizationId()!,
                    member_id: form.value.member_id,
                    date: form.value.date,
                    status: form.value.status,
                    duration_mode: form.value.duration_mode,
                    start_time: form.value.start_time,
                    end_time: form.value.end_time,
                    note: form.value.note || undefined,
                }),
            'Attendance saved'
        );
        showModal.value = false;
        await queryClient.invalidateQueries({ queryKey: ['attendances'] });
        await load();
    } finally {
        saving.value = false;
    }
}

async function remove(attendance: Attendance) {
    if (!window.confirm('Delete this attendance marker?')) {
        return;
    }
    await handleApiRequestNotifications(
        () => deleteAttendance(getCurrentOrganizationId()!, attendance.id),
        'Attendance deleted'
    );
    await queryClient.invalidateQueries({ queryKey: ['attendances'] });
    await load();
}

function canEdit(memberId: string): boolean {
    if (memberId === getCurrentMembershipId()) {
        return canManageOwnAttendance();
    }
    const target = memberById.value.get(memberId);
    if (!target) {
        return false;
    }
    return canUpdateAttendanceForRole(getCurrentRole(), target.role, canUpdateAllAttendances());
}

const editableMembers = computed(() => members.value.filter((member) => canEdit(member.id)));

function memberName(memberId: string): string {
    return memberById.value.get(memberId)?.name ?? 'Unknown member';
}

function formatDate(date: string): string {
    return getLocalizedDayJs(date).format('DD MMM YYYY');
}

function formatTime(value: string): string {
    return getLocalizedDayJs(value).format('HH:mm');
}
</script>

<template>
    <AppLayout title="Attendance" data-testid="attendance_view">
        <MainContainer
            class="py-5 border-b border-default-background-separator flex flex-wrap gap-y-3 justify-between items-center">
            <PageTitle :icon="CalendarIcon" title="Attendance" />
            <PrimaryButton @click="openCreate"> Mark attendance </PrimaryButton>
        </MainContainer>
        <MainContainer class="py-4">
            <div class="flex flex-wrap gap-3 mb-4">
                <Field class="w-full sm:w-72">
                    <FieldLabel for="filter_member">Member</FieldLabel>
                    <Select v-model="memberFilter">
                        <SelectTrigger id="filter_member">
                            <SelectValue placeholder="All members" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem :value="ALL_MEMBERS_VALUE">All members</SelectItem>
                            <SelectItem
                                v-for="member in members"
                                :key="member.id"
                                :value="member.id">
                                {{ member.name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </Field>
                <Field class="w-full sm:w-44">
                    <FieldLabel for="filter_start">Start</FieldLabel>
                    <TextInput id="filter_start" v-model="startDate" type="date" />
                </Field>
                <Field class="w-full sm:w-44">
                    <FieldLabel for="filter_end">End</FieldLabel>
                    <TextInput id="filter_end" v-model="endDate" type="date" />
                </Field>
            </div>

            <div v-if="isLoading" class="flex justify-center items-center py-12">
                <LoadingSpinner />
            </div>
            <div v-else class="overflow-x-auto">
                <table class="min-w-full text-sm" data-testid="attendance_table">
                    <thead>
                        <tr class="text-left text-text-tertiary">
                            <th class="py-2 pr-4 font-medium">Member</th>
                            <th class="py-2 pr-4 font-medium">Date</th>
                            <th class="py-2 pr-4 font-medium">Status</th>
                            <th class="py-2 pr-4 font-medium">Time</th>
                            <th class="py-2 pr-4 font-medium">Duration</th>
                            <th class="py-2 pr-4 font-medium">Note</th>
                            <th class="py-2 pr-4 font-medium text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="attendances.length === 0">
                            <td colspan="7" class="py-8 text-center text-text-secondary">
                                No attendance markers in this period.
                            </td>
                        </tr>
                        <tr
                            v-for="attendance in attendances"
                            :key="attendance.id"
                            class="border-t border-default-background-separator">
                            <td class="py-2 pr-4 text-text-primary font-medium">
                                {{ memberName(attendance.member_id) }}
                            </td>
                            <td class="py-2 pr-4 text-text-secondary whitespace-nowrap">
                                {{ formatDate(attendance.date) }}
                            </td>
                            <td class="py-2 pr-4 text-text-secondary capitalize">
                                {{ ATTENDANCE_STATUS_LABELS[attendance.status] }}
                            </td>
                            <td class="py-2 pr-4 text-text-secondary whitespace-nowrap">
                                {{ formatTime(attendance.start_time) }} -
                                {{ formatTime(attendance.end_time) }}
                            </td>
                            <td class="py-2 pr-4 text-text-secondary">
                                {{ ATTENDANCE_DURATION_MODE_LABELS[attendance.duration_mode] }}
                            </td>
                            <td class="py-2 pr-4 text-text-secondary max-w-64 truncate">
                                {{ attendance.note || '—' }}
                            </td>
                            <td class="py-2 text-right">
                                <SecondaryButton
                                    v-if="canEdit(attendance.member_id)"
                                    size="small"
                                    @click="openEdit(attendance)">
                                    Edit
                                </SecondaryButton>
                                <button
                                    v-if="canEdit(attendance.member_id)"
                                    class="ml-2 text-text-tertiary hover:text-destructive"
                                    @click="remove(attendance)">
                                    <TrashIcon class="w-4 h-4" />
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </MainContainer>

        <DialogModal closeable :show="showModal" @close="showModal = false" @submit="submit()">
            <template #title>Mark attendance</template>
            <template #content>
                <div class="pb-5 pt-2 space-y-4">
                    <Field>
                        <FieldLabel for="att_member">Member</FieldLabel>
                        <Select v-model="form.member_id">
                            <SelectTrigger id="att_member">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="member in editableMembers"
                                    :key="member.id"
                                    :value="member.id">
                                    {{ member.name }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </Field>
                    <Field>
                        <FieldLabel for="att_date">Date</FieldLabel>
                        <TextInput id="att_date" v-model="form.date" type="date" />
                    </Field>
                    <Field>
                        <FieldLabel for="att_status">Status</FieldLabel>
                        <Select v-model="form.status">
                            <SelectTrigger id="att_status">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="(label, value) in ATTENDANCE_STATUS_LABELS"
                                    :key="value"
                                    :value="value">
                                    {{ label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </Field>
                    <Field>
                        <FieldLabel for="att_mode">Duration</FieldLabel>
                        <Select v-model="form.duration_mode">
                            <SelectTrigger id="att_mode">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="(label, value) in ATTENDANCE_DURATION_MODE_LABELS"
                                    :key="value"
                                    :value="value">
                                    {{ label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </Field>
                    <div class="grid grid-cols-2 gap-3">
                        <Field>
                            <FieldLabel for="att_start">Start</FieldLabel>
                            <TextInput id="att_start" v-model="form.start_time" type="time" />
                        </Field>
                        <Field>
                            <FieldLabel for="att_end">End</FieldLabel>
                            <TextInput id="att_end" v-model="form.end_time" type="time" />
                        </Field>
                    </div>
                    <Field>
                        <FieldLabel for="att_note">Note</FieldLabel>
                        <TextInput id="att_note" v-model="form.note" type="text" />
                    </Field>
                </div>
            </template>
            <template #footer>
                <SecondaryButton @click="showModal = false">Cancel</SecondaryButton>
                <PrimaryButton
                    class="ms-3"
                    :class="{ 'opacity-25': saving }"
                    :disabled="saving"
                    @click="submit()">
                    Save
                </PrimaryButton>
            </template>
        </DialogModal>
    </AppLayout>
</template>
