<script setup>
import { Card, CardContent, CardHeader, CardTitle } from '@/Components/Ui/card';
import EmptyState from '@/Components/Ui/EmptyState.vue';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/Ui/table';
import { formatNumber } from './format';

defineProps({
    widget: { type: Object, required: true },
    data: { type: Object, default: null },
});
</script>

<template>
    <Card class="overflow-hidden">
        <CardHeader><CardTitle class="text-sm font-bold tracking-[-0.015em]">{{ widget.title }}</CardTitle></CardHeader>
        <Table v-if="data?.rows?.length">
            <TableHeader><TableRow><TableHead>Value</TableHead><TableHead class="text-right">Count</TableHead></TableRow></TableHeader>
            <TableBody>
                <TableRow v-for="row in data.rows" :key="row.label">
                    <TableCell class="font-medium">{{ row.label || 'Unspecified' }}</TableCell>
                    <TableCell class="text-right font-mono tabular-nums">{{ formatNumber(row.value) }}</TableCell>
                </TableRow>
            </TableBody>
        </Table>
        <CardContent v-else><EmptyState icon="activity" title="No table data" description="Data will appear after records are ingested." /></CardContent>
    </Card>
</template>
