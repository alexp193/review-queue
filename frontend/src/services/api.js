import axios from 'axios'

const api = axios.create({
  baseURL: `${import.meta.env.VITE_API_BASE_URL}/api`,
  headers: { 'Content-Type': 'application/json' },
})

/**
 * Fetch a paginated list of items.
 * @param {Object} params - status, search, sort, direction, page, per_page
 */
export function fetchItems(params = {}) {
  // Remove empty string values so they don't show up as query params
  const cleaned = Object.fromEntries(
    Object.entries(params).filter(([, v]) => v !== '' && v !== null && v !== undefined)
  )
  return api.get('/items', { params: cleaned })
}

/**
 * Fetch a single item by ID.
 */
export function fetchItem(id) {
  return api.get(`/items/${id}`)
}

/**
 * Submit a new item to the queue.
 * @param {{ title: string, content: string }} data
 */
export function createItem(data) {
  return api.post('/items', data)
}

/**
 * Approve or reject a pending item.
 * @param {number} id
 * @param {{ action: 'approve'|'reject', note?: string }} data
 */
export function reviewItem(id, data) {
  return api.post(`/items/${id}/review`, data)
}

export default api
