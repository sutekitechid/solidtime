<script setup lang="ts">
import MainContainer from '@/packages/ui/src/MainContainer.vue';
import Badge from '@/packages/ui/src/Badge.vue';
import type { Member } from '@/packages/api/src';
import { getLocalizedDayJs, formatReportingDuration } from '@/packages/ui/src/utils/time';
import {
    ATTENDANCE_STATUS_LABELS,
    effectiveDurationSeconds,
    type Attendance,
} from '@/utils/attendance';
import { computed } from 'vue';

const props = defineProps<{
    attendance: Attendance;
    members?: Member[];
}>();

const statusLabel = computed(() => ATTENDANCE_STATUS_LABELS[props.attendance.status]);

const memberName = computed(() => {
    const member = props.members?.find((m) => m.user_id === props.attendance.user_id);

    return member?.name ?? '';
});

const dateLabel = computed(() => getLocalizedDayJs(props.attendance.date).format('DD MMM YYYY'));

const timeLabel = computed(() => {
    const start = getLocalizedDayJs(props.attendance.start_time).format('HH:mm');
    const end = getLocalizedDayJs(props.attendance.end_time).format('HH:mm');

    return `${start} - ${end}`;
});

const durationLabel = computed(() =>
    formatReportingDuration(effectiveDurationSeconds(props.attendance), 'hours-minutes')
);
</script>

<template>
    <div
        class="border-b border-default-background-separator transition min-w-0 bg-row-background"
        data-testid="attendance_row">
        <MainContainer class="min-w-0">
            <div class="@xl:flex py-2 min-w-0 items-center justify-between group">
                <!-- Desktop layout -->
                <div class="hidden @lg:flex items-center min-w-0">
                    <Badge>{{ statusLabel }}</Badge>
                    <span
                        v-if="attendance.note"
                        class="ml-3 min-w-0 truncate text-sm text-text-secondary">
                        {{ attendance.note }}
                    </span>
                </div>
                <div class="hidden @lg:flex items-center space-x-4 shrink-0">
                    <div v-if="memberName" class="text-sm px-2">{{ memberName }}</div>
                    <div class="text-sm text-text-secondary whitespace-nowrap">
                        {{ dateLabel }}
                    </div>
                    <div class="text-sm text-text-secondary whitespace-nowrap">
                        {{ timeLabel }}
                    </div>
                    <div class="text-sm text-text-secondary min-w-[80px] text-right">
                        {{ durationLabel }}
                    </div>
                </div>
                <!-- Mobile layout -->
                <div class="@lg:hidden">
                    <div class="flex items-center justify-between min-w-0">
                        <div class="flex items-center min-w-0">
                            <Badge>{{ statusLabel }}</Badge>
                            <span
                                v-if="attendance.note"
                                class="ml-3 min-w-0 truncate text-sm text-text-secondary">
                                {{ attendance.note }}
                            </span>
                        </div>
                        <div class="text-sm text-text-secondary shrink-0">
                            {{ durationLabel }}
                        </div>
                    </div>
                    <div
                        class="flex items-center justify-between mt-1 text-sm text-text-secondary">
                        <div class="truncate">{{ memberName }}</div>
                        <div class="whitespace-nowrap shrink-0">
                            {{ dateLabel }} · {{ timeLabel }}
                        </div>
                    </div>
                </div>
            </div>
        </MainContainer>
    </div>
</template>
