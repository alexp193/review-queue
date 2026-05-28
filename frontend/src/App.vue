<script setup>
/**
 * App.vue — Root component
 *
 * Owns all application state. Child components receive data via props
 * and communicate back via emitted events.
 *
 * State:
 *   items       — current page of items from the API
 *   pagination  — meta from the API paginator
 *   filters     — status, search, sort, direction (drives the API query)
 *   currentPage — current page number (reset to 1 on filter change)
 *   selectedItem — item currently open in the detail modal
 *   loading / modalLoading / formLoading — per-operation loading flags
 *   error / modalError / formErrors — per-operation error state
 *   showForm    — toggles the inline submission form
 */
import { ref, reactive, onMounted } from 'vue'
import { fetchItems, createItem, reviewItem } from './services/api.js'
import QueueFilters from './components/QueueFilters.vue'
import ItemList from './components/ItemList.vue'
import ItemForm from './components/ItemForm.vue'
import ItemDetailModal from './components/ItemDetailModal.vue'

// ── State ──────────────────────────────────────────────────────────────────

const items       = ref([])
const pagination  = reactive({ current_page: 1, last_page: 1, per_page: 20, total: 0 })
const filters     = reactive({ status: 'pending', search: '', sort: 'created_at', direction: 'desc' })
const currentPage = ref(1)

const selectedItem  = ref(null)
const showForm      = ref(false)

const loading      = ref(false)
const formLoading  = ref(false)
const modalLoading = ref(false)

const error       = ref(null)
const formErrors  = ref({})
const modalError  = ref(null)

const formRef = ref(null) // ref to ItemForm component for calling reset()

// ── Data loading ───────────────────────────────────────────────────────────

async function loadItems() {
  loading.value = true
  error.value = null
  try {
    const params = {
      ...filters,
      page: currentPage.value,
      per_page: 20,
    }
    const res = await fetchItems(params)
    items.value = res.data.data
    Object.assign(pagination, res.data.meta)
  } catch (err) {
    error.value = extractErrorMessage(err, 'Failed to load items. Is the backend running?')
  } finally {
    loading.value = false
  }
}

// Load on mount
onMounted(loadItems)

// ── Filter changes ─────────────────────────────────────────────────────────

function onFilterChange(newFilters) {
  Object.assign(filters, newFilters)
  currentPage.value = 1  // Reset to page 1 whenever filters change
  loadItems()
}

function onPageChange(page) {
  currentPage.value = page
  loadItems()
}

// ── Create item ────────────────────────────────────────────────────────────

async function handleCreate(data) {
  formLoading.value = true
  formErrors.value = {}
  try {
    await createItem(data)
    showForm.value = false
    formRef.value?.reset()
    // Reload items — if we are on the pending filter the new item will appear
    await loadItems()
  } catch (err) {
    if (err.response?.status === 422) {
      formErrors.value = err.response.data.errors ?? {}
    } else {
      formErrors.value = { _general: [extractErrorMessage(err, 'Failed to submit item.')] }
    }
  } finally {
    formLoading.value = false
  }
}

// ── Review item ────────────────────────────────────────────────────────────

async function handleReview({ action, note }) {
  modalLoading.value = true
  modalError.value = null
  try {
    const res = await reviewItem(selectedItem.value.id, { action, note })
    // Close the modal and reload so the item leaves the pending queue
    selectedItem.value = null
    await loadItems()
  } catch (err) {
    modalError.value = extractErrorMessage(err, 'Failed to submit review.')
  } finally {
    modalLoading.value = false
  }
}

// ── Modal ──────────────────────────────────────────────────────────────────

function openItem(item) {
  selectedItem.value = item
  modalError.value = null
}

function closeModal() {
  selectedItem.value = null
  modalError.value = null
}

// ── Helpers ────────────────────────────────────────────────────────────────

function extractErrorMessage(err, fallback) {
  return err.response?.data?.message ?? err.message ?? fallback
}
</script>

<template>
  <!-- Sticky app header -->
  <header class="app-header">
    <h1>Review Queue</h1>
    <button class="btn btn-primary btn-sm" @click="showForm = !showForm">
      {{ showForm ? '× Cancel' : '+ Submit Item' }}
    </button>
  </header>

  <main class="app-main">

    <!-- Inline submission form (toggled by header button) -->
    <ItemForm
      v-if="showForm"
      ref="formRef"
      :loading="formLoading"
      :api-errors="formErrors"
      @submit="handleCreate"
      @close="showForm = false"
    />

    <!-- General API error from list loading shown as error box -->
    <div v-if="error && !loading" class="error-box">{{ error }}</div>

    <!-- Filter bar -->
    <QueueFilters
      :filters="filters"
      @change="onFilterChange"
    />

    <!-- Item list with pagination -->
    <ItemList
      :items="items"
      :loading="loading"
      :error="null"
      :pagination="pagination"
      @select="openItem"
      @page-change="onPageChange"
    />

  </main>

  <!-- Item detail modal -->
  <ItemDetailModal
    v-if="selectedItem"
    :item="selectedItem"
    :loading="modalLoading"
    :error="modalError"
    @review="handleReview"
    @close="closeModal"
  />
</template>
