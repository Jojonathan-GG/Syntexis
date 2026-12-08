<script setup>
import { Button } from '@/Components/Ui/button';

const props = defineProps({
    node: { type: Object, required: true },
    data: { type: Object, default: null },
});

const emit = defineEmits(['invoke']);

// Fires only on a real click: nothing in the catalog may act on mount.
function fire() {
    emit('invoke', {
        function: props.node.props.function,
        target: props.node.props.target,
        nodeId: props.node.id,
    });
}
</script>

<template>
    <div :data-node-id="node.id">
        <Button variant="outline" size="sm" data-control @click="fire">
            {{ node.props.label }}
        </Button>
    </div>
</template>
