<script setup>
import { auditStamp } from '../audit'

defineProps({
    record: { type: Object, default: () => ({}) },
})
</script>

<template>
    <p class="mt-1 text-xs text-slate-500">
        <span>Created by <span class="text-slate-700">{{ auditStamp(record?.created_by, record?.created_at) }}</span></span>
        <span aria-hidden="true"> · </span>
        <span>Last modified by <span class="text-slate-700">{{ auditStamp(record?.updated_by, record?.updated_at) }}</span></span>
    </p>
</template>
