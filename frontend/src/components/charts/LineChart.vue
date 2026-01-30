<template>
  <Line
    v-if="chartData.labels && chartData.labels.length > 0"
    :data="chartData"
    :options="mergedOptions"
  />
  <div
    v-else
    class="h-75 flex items-center justify-center text-muted-foreground bg-muted/20 rounded-lg border-2 border-dashed"
  >
    No data available for chart
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { Line } from 'vue-chartjs'
import {
  Chart as ChartJS,
  Title,
  Tooltip,
  Legend,
  LineElement,
  PointElement,
  CategoryScale,
  LinearScale,
  Filler,
} from 'chart.js'

ChartJS.register(
  CategoryScale,
  LinearScale,
  LineElement,
  PointElement,
  Title,
  Tooltip,
  Legend,
  Filler,
)

const props = defineProps({
  chartData: {
    type: Object,
    required: true,
  },
  chartOptions: {
    type: Object,
    default: () => ({}),
  },
})

const defaultOptions = {
  responsive: true,
  maintainAspectRatio: false,
  plugins: {
    legend: { position: 'top' },
  },
  scales: {
    y: {
      beginAtZero: true,
      grid: {
        color: 'rgba(0,0,0,0.05)',
      },
    },
    x: {
      grid: {
        display: false,
      },
    },
  },
  elements: {
    line: {
      tension: 0.3,
    },
    point: {
      radius: 3,
    },
  },
}

const mergedOptions = computed(() => ({
  ...defaultOptions,
  ...props.chartOptions,
}))
</script>
