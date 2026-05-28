<script setup>
/**
 * ItemList
 *
 * Renders a list of items with their status badge, risk score, and date.
 * Handles loading, error, and empty states.
 * Shows Previous/Next pagination controls.
 *
 * Emits 'select' with an item object when a row is clicked.
 * Emits 'page-change' with a new page number.
 */

const props = defineProps({
  items: {
    type: Array,
    default: () => [],
  },
  loading: Boolean,
  error: {
    type: String,
    default: null,
  },
  pagination: {
    type: Object,
    default: () => ({ current_page: 1, last_page: 1, per_page: 20, total: 0 }),
  },
})

const emit = defineEmits(['select', 'page-change'])

/**
 * Return a risk-level CSS class based on the numeric score.
 * Thresholds match ModerationHeuristicService constants.
 */
function riskClass(score) {
  if (score >= 70) return 'risk-high'
  if (score >= 40) return 'risk-medium'
  return 'risk-low'
}

function formatDate(iso) {
  if (!iso) return ''
  return new Date(iso).toLocaleDateString('en-US', {
    month: 'short', day: 'numeric', year: 'numeric',
  })
}
</script>

<template>
  <!-- Loading state -->
  <div v-if="loading" class="loading-overlay">
    <span class="spinner"></span>
    <span>Loading items...</span>
  </div>

  <!-- Error state -->
  <div v-else-if="error" class="error-box">
    {{ error }}
  </div>

  <!-- Items list -->
  <template v-else>
    <div class="card">
      <!-- Empty state -->
      <div v-if="!items.length" class="empty-state">
        <p>No items found.</p>
        <p style="font-size:12px; margin-top:4px">Try adjusting the filter or submitting a new item.</p>
      </div>

      <!-- Item rows -->
      <div
        v-for="item in items"
        :key="item.id"
        class="item-row"
        @click="emit('select', item)"
        :title="`Click to review: ${item.title}`"
      >
        <!-- Title -->
        <span class="item-title">{{ item.title }}</span>

        <!-- Meta: badges and date -->
        <div class="item-meta">
          <span :class="`risk-score ${riskClass(item.risk_score)}`">
            Risk {{ item.risk_score }}
          </span>
          <span :class="`badge badge-${item.status}`">{{ item.status }}</span>
          <span class="item-date">{{ formatDate(item.created_at) }}</span>
        </div>
      </div>
    </div>

    <!-- Pagination -->
    <div v-if="pagination.last_page > 1" class="pagination">
      <button
        class="btn btn-ghost btn-sm"
        :disabled="pagination.current_page <= 1"
        @click="emit('page-change', pagination.current_page - 1)"
      >
        ← Prev
      </button>

      <span>Page {{ pagination.current_page }} of {{ pagination.last_page }} ({{ pagination.total }} total)</span>

      <button
        class="btn btn-ghost btn-sm"
        :disabled="pagination.current_page >= pagination.last_page"
        @click="emit('page-change', pagination.current_page + 1)"
      >
        Next →
      </button>
    </div>

    <!-- Show total count when on single page -->
    <div v-else-if="pagination.total > 0" class="pagination" style="color:var(--color-muted)">
      {{ pagination.total }} item{{ pagination.total !== 1 ? 's' : '' }}
    </div>
  </template>
</template>
