<script setup>
/**
 * ItemDetailModal
 *
 * Full detail view of a single item in a modal overlay.
 * Shows: title, status, heuristic results (risk_score, flags, suggested_action), content.
 * If the item is pending, shows approve/reject controls with optional note.
 * If already reviewed, shows reviewer note and reviewed_at.
 *
 * Emits 'review' with { action, note } when approve/reject is submitted.
 * Emits 'close' when the backdrop or close button is clicked.
 */
import { ref } from 'vue'

const props = defineProps({
  item: {
    type: Object,
    required: true,
  },
  loading: Boolean,
  error: {
    type: String,
    default: null,
  },
})

const emit = defineEmits(['review', 'close'])

const note = ref('')

function riskClass(score) {
  if (score >= 70) return 'risk-high'
  if (score >= 40) return 'risk-medium'
  return 'risk-low'
}

function actionClass(action) {
  return `action-${action}`
}

function formatDate(iso) {
  if (!iso) return '—'
  return new Date(iso).toLocaleString('en-US', {
    month: 'short', day: 'numeric', year: 'numeric',
    hour: '2-digit', minute: '2-digit',
  })
}

function handleReview(action) {
  emit('review', { action, note: note.value.trim() || null })
}

function onBackdropClick(event) {
  // Only close if clicking the backdrop itself, not the modal content
  if (event.target === event.currentTarget) {
    emit('close')
  }
}
</script>

<template>
  <div class="modal-backdrop" @click="onBackdropClick">
    <div class="modal" role="dialog" aria-modal="true" :aria-labelledby="`modal-title-${item.id}`">

      <!-- Header -->
      <div class="modal-header">
        <h2 :id="`modal-title-${item.id}`">{{ item.title }}</h2>
        <button class="btn-close" @click="emit('close')" aria-label="Close">×</button>
      </div>

      <!-- Body -->
      <div class="modal-body">

        <!-- Status + submitted date -->
        <div style="display:flex; align-items:center; gap:10px; margin-bottom:16px; flex-wrap:wrap">
          <span :class="`badge badge-${item.status}`">{{ item.status }}</span>
          <span style="font-size:12px; color:var(--color-muted)">Submitted {{ formatDate(item.created_at) }}</span>
        </div>

        <!-- Moderation heuristic results -->
        <div class="heuristic-section">
          <div class="section-label">Moderation Analysis</div>

          <div class="heuristic-row">
            <span style="font-size:12px; color:var(--color-muted); min-width:100px">Risk score</span>
            <span :class="`risk-score ${riskClass(item.risk_score)}`">{{ item.risk_score }}/100</span>
          </div>

          <div class="heuristic-row">
            <span style="font-size:12px; color:var(--color-muted); min-width:100px">Suggested</span>
            <span :class="`action-chip ${actionClass(item.suggested_action)}`">
              {{ item.suggested_action }}
            </span>
          </div>

          <div class="heuristic-row">
            <span style="font-size:12px; color:var(--color-muted); min-width:100px">Flags</span>
            <ul v-if="item.flags && item.flags.length" class="flags-list">
              <li v-for="flag in item.flags" :key="flag" class="flag-tag">{{ flag }}</li>
            </ul>
            <span v-else style="font-size:12px; color:var(--color-muted)">None</span>
          </div>
        </div>

        <!-- Full content -->
        <div class="content-label">Content</div>
        <div class="content-text">{{ item.content }}</div>

        <hr class="divider" />

        <!-- Already reviewed: show review details -->
        <template v-if="item.status !== 'pending'">
          <div class="content-label" style="margin-bottom:6px">Review details</div>
          <div style="font-size:13px; color:var(--color-muted); margin-bottom:4px">
            Reviewed {{ formatDate(item.reviewed_at) }}
          </div>
          <div v-if="item.reviewer_note" style="font-size:14px; margin-top:8px; padding:10px 12px; background:#f8fafc; border-radius:6px; border:1px solid var(--color-border)">
            {{ item.reviewer_note }}
          </div>
          <div v-else style="font-size:13px; color:var(--color-muted); font-style:italic">No reviewer note</div>
        </template>

        <!-- Pending: show review controls -->
        <template v-else>
          <div class="field">
            <label for="reviewer-note">Reviewer note <span style="color:var(--color-muted); font-weight:400">(optional)</span></label>
            <textarea
              id="reviewer-note"
              v-model="note"
              rows="3"
              placeholder="Add a note explaining your decision..."
              maxlength="1000"
              :disabled="loading"
            ></textarea>
          </div>
        </template>

        <!-- Error display -->
        <div v-if="error" class="error-box" style="margin-top:12px; margin-bottom:0">
          {{ error }}
        </div>
      </div>

      <!-- Footer: action buttons for pending items -->
      <div v-if="item.status === 'pending'" class="modal-footer">
        <button
          class="btn btn-primary"
          :disabled="loading"
          @click="handleReview('approve')"
        >
          <span v-if="loading" class="spinner"></span>
          Approve
        </button>
        <button
          class="btn btn-danger"
          :disabled="loading"
          @click="handleReview('reject')"
        >
          <span v-if="loading" class="spinner"></span>
          Reject
        </button>
        <button class="btn btn-ghost" :disabled="loading" @click="emit('close')">
          Cancel
        </button>
      </div>

      <!-- Footer: close only for reviewed items -->
      <div v-else class="modal-footer">
        <button class="btn btn-ghost" @click="emit('close')">Close</button>
      </div>

    </div>
  </div>
</template>
