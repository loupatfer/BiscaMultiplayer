<template>
  <Doughnut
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
import { Doughnut } from 'vue-chartjs'
import { Chart as ChartJS, Title, Tooltip, Legend, ArcElement } from 'chart.js'

ChartJS.register(ArcElement, Title, Tooltip, Legend)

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
    legend: {
      position: 'bottom',
      labels: {
        padding: 20,
        usePointStyle: true,
      },
    },
  },
  cutout: '60%',
}

const mergedOptions = computed(() => ({
  ...defaultOptions,
  ...props.chartOptions,
}))
</script>
