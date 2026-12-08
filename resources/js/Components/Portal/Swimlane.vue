<script setup>
import { computed, useId } from 'vue';

/**
 * A process as a swimlane flowchart: one lane per person or system, steps
 * left to right. steps: [[lane, text, highlight?]].
 */
const props = defineProps({
    title: { type: String, required: true },
    steps: { type: Array, required: true },
});

const SYSTEMS = ['IMIS', 'Leave module', 'DTR module'];
const id = useId();

const wrap = (text, max) =>
    text.split(' ').reduce((lines, word) => {
        const last = lines.at(-1);
        if (last && `${last} ${word}`.length <= max) lines[lines.length - 1] = `${last} ${word}`;
        else lines.push(word);
        return lines;
    }, []);

const rank = (lane) => {
    if (SYSTEMS.includes(lane)) return 99;
    const first = ['Employee', 'Supervisor', 'HRD'].indexOf(lane);
    return first === -1 ? 50 : first;
};

const chart = computed(() => {
    const names = [...new Set(props.steps.map(([lane]) => lane))].sort((a, b) => rank(a) - rank(b));
    const texts = props.steps.map(([, text]) => wrap(text, 21));
    const boxHeight = Math.max(...texts.map((lines) => lines.length)) * 15 + 20;
    const laneHeight = boxHeight + 36;
    const lanes = names.map((name, index) => ({ name, y: index * laneHeight, lines: wrap(name, 13) }));
    const boxes = props.steps.map(([lane, , highlight], index) => ({
        x: 130 + index * 172,
        y: names.indexOf(lane) * laneHeight + laneHeight / 2,
        lines: texts[index],
        system: SYSTEMS.includes(lane),
        highlight: Boolean(highlight),
    }));
    const edges = boxes.slice(1).map((to, index) => {
        const from = boxes[index];
        const start = from.x + 148;
        return { d: `M${start} ${from.y} H${(start + to.x) / 2} V${to.y} H${to.x}`, highlight: to.highlight };
    });

    return { width: 130 + props.steps.length * 172, height: names.length * laneHeight, laneHeight, boxHeight, lanes, boxes, edges };
});

const label = computed(() => `${props.title}: ${props.steps.map(([lane, text], index) => `${index + 1}. ${lane}: ${text}`).join('; ')}`);
const lineY = (middle, index, count) => middle + 4 + (index - (count - 1) / 2) * 15;
</script>

<template>
    <!-- Scrolls sideways on small screens rather than shrinking the text. -->
    <div class="overflow-x-auto rounded-xl border border-border-strong/60 bg-surface shadow-sm" tabindex="0">
        <svg
            :viewBox="`0 0 ${chart.width} ${chart.height}`"
            :style="{ minWidth: `${Math.round(chart.width * 0.85)}px`, maxWidth: `${chart.width}px` }"
            class="block h-auto w-full"
            role="img"
            :aria-label="label"
        >
            <defs>
                <marker :id="`${id}-arrow`" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto"><path d="M0 1 L10 5 L0 9 z" class="fill-text-muted" /></marker>
                <marker :id="`${id}-accent`" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto"><path d="M0 1 L10 5 L0 9 z" class="fill-link" /></marker>
            </defs>
            <g v-for="(lane, index) in chart.lanes" :key="lane.name">
                <rect x="0" :y="lane.y" :width="chart.width" :height="chart.laneHeight" :class="index % 2 ? 'fill-surface' : 'fill-surface-muted'" />
                <rect x="0" :y="lane.y" width="112" :height="chart.laneHeight" class="fill-info-bg" />
                <!-- Lines between lanes and beside the lane names. -->
                <line v-if="index" x1="0" :x2="chart.width" :y1="lane.y" :y2="lane.y" class="stroke-border-strong/50" />
                <line x1="112" x2="112" :y1="lane.y" :y2="lane.y + chart.laneHeight" class="stroke-border-strong/50" />
                <text v-for="(line, i) in lane.lines" :key="line" x="10" :y="lineY(lane.y + chart.laneHeight / 2, i, lane.lines.length)" class="fill-text text-xs font-semibold">{{ line }}</text>
            </g>
            <path
                v-for="edge in chart.edges"
                :key="edge.d"
                :d="edge.d"
                fill="none"
                :class="edge.highlight ? 'stroke-link stroke-2' : 'stroke-text-muted'"
                :marker-end="`url(#${id}-${edge.highlight ? 'accent' : 'arrow'})`"
            />
            <g v-for="(box, index) in chart.boxes" :key="index">
                <rect :x="box.x" :y="box.y - chart.boxHeight / 2" width="148" :height="chart.boxHeight" rx="8" :class="box.system ? 'fill-info-bg stroke-link/50' : 'fill-surface stroke-text-muted/40'" class="stroke-[1.5] drop-shadow-sm" />
                <text v-for="(line, i) in box.lines" :key="i" :x="box.x + 74" :y="lineY(box.y, i, box.lines.length)" text-anchor="middle" class="fill-text text-xs font-medium">{{ line }}</text>
            </g>
        </svg>
    </div>
</template>
