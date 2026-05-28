<script setup>
/**
 * QueueFilters
 *
 * Displays status tabs, search input, sort dropdown, and direction toggle.
 * Emits 'change' with the full updated filters object whenever anything changes.
 * The parent resets the page to 1 on any filter change.
 */

const props = defineProps({
  filters: {
    type: Object,
    required: true,
    // { status, search, sort, direction }
  },
})

const emit = defineEmits(['change'])

const STATUSES = [
  { value: 'all',      label: 'All' },
  { value: 'pending',  label: 'Pending' },
  { value: 'approved', label: 'Approved' },
  { value: 'rejected', label: 'Rejected' },
]

const SORT_OPTIONS = [
  { value: 'created_at', label: 'Date submitted' },
  { value: 'risk_score', label: 'Risk score' },
  { value: 'status',     label: 'Status' },
]

function update(patch) {
  emit('change', { ...props.filters, ...patch })
}

let searchTimeout = null
function onSearchInput(event) {
  clearTimeout(searchTimeout)
  searchTimeout = setTimeout(() => {
    update({ search: event.target.value })
  }, 300)
}

function toggleDirection() {
  update({ direction: props.filters.direction === 'asc' ? 'desc' : 'asc' })
}
</script>

<template>
  <div class="filter-bar">
    <!-- Status tabs -->
    <div class="status-tabs">
      <button
        v-for="s in STATUSES"
        :key="s.value"
        :class="['tab-btn', { active: filters.status === s.value }]"
        @click="update({ status: s.value })"
      >
        {{ s.label }}
      </button>
    </div>

    <!-- Search + sort on the right -->
    <div class="filter-right">
      <input
        type="text"
        class="search-input"
        placeholder="Search..."
        :value="filters.search"
        @input="onSearchInput"
      />

      <select :value="filters.sort" @change="update({ sort: $event.target.value })">
        <option v-for="o in SORT_OPTIONS" :key="o.value" :value="o.value">
          {{ o.label }}
        </option>
      </select>

      <button class="btn btn-ghost btn-sm" @click="toggleDirection" :title="filters.direction === 'asc' ? 'Sort ascending' : 'Sort descending'">
        {{ filters.direction === 'asc' ? '↑ Asc' : '↓ Desc' }}
      </button>
    </div>
  </div>
</template>
