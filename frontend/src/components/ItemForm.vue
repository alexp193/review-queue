<script setup>
/**
 * ItemForm
 *
 * Form for submitting a new item to the queue.
 * Emits 'submit' with { title, content } when the form is submitted.
 * Emits 'close' when the cancel button is clicked.
 * Shows validation errors from the API if provided.
 */
import { ref, reactive } from 'vue'

const props = defineProps({
  loading: Boolean,
  apiErrors: {
    type: Object,
    default: () => ({}),
  },
})

const emit = defineEmits(['submit', 'close'])

const form = reactive({ title: '', content: '' })

function handleSubmit() {
  if (!form.title.trim() || !form.content.trim()) return
  emit('submit', { title: form.title, content: form.content })
}

function reset() {
  form.title = ''
  form.content = ''
}

// Expose reset so parent can clear form after successful submit
defineExpose({ reset })
</script>

<template>
  <div class="card form-panel">
    <div class="form-panel-header">
      <h3>Submit New Item</h3>
      <button class="btn-close" @click="emit('close')" aria-label="Close">×</button>
    </div>

    <form class="form-panel-body" @submit.prevent="handleSubmit">
      <div class="field">
        <label for="item-title">Title <span style="color:var(--color-danger)">*</span></label>
        <input
          id="item-title"
          v-model="form.title"
          type="text"
          placeholder="Short descriptive title"
          maxlength="255"
          :disabled="loading"
          required
        />
        <span v-if="apiErrors.title" class="field-error">{{ apiErrors.title[0] }}</span>
      </div>

      <div class="field">
        <label for="item-content">Content <span style="color:var(--color-danger)">*</span></label>
        <textarea
          id="item-content"
          v-model="form.content"
          rows="4"
          placeholder="Full content of the item to be reviewed..."
          maxlength="5000"
          :disabled="loading"
          required
        ></textarea>
        <span v-if="apiErrors.content" class="field-error">{{ apiErrors.content[0] }}</span>
      </div>

      <div style="display:flex; gap:8px">
        <button type="submit" class="btn btn-primary" :disabled="loading || !form.title.trim() || !form.content.trim()">
          <span v-if="loading" class="spinner"></span>
          {{ loading ? 'Submitting...' : 'Submit Item' }}
        </button>
        <button type="button" class="btn btn-ghost" :disabled="loading" @click="emit('close')">
          Cancel
        </button>
      </div>
    </form>
  </div>
</template>
