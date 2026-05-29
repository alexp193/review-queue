/**
 * API Error Utility
 *
 * Normalizes all API errors to a consistent shape for easy handling
 * across the frontend.
 */

/**
 * Parse an API error response into a user-friendly message.
 *
 * Handles different error response formats:
 * - Structured API errors with error.code and error.message
 * - Laravel validation errors
 * - Network errors
 * - Generic errors
 *
 * @param {Error} error - The error object from axios or fetch
 * @returns {Object} Normalized error object with code and message
 */
export function parseApiError(error) {
  // Network error (no response from server)
  if (!error.response) {
    return {
      code: 'NETWORK_ERROR',
      message: 'Network error. Please check your connection and try again.',
      status: null,
    };
  }

  const { status, data } = error.response;

  // Structured API error response (our ApiException format)
  if (data?.error?.code && data?.error?.message) {
    return {
      code: data.error.code,
      message: data.error.message,
      status,
      details: data.error.details || {},
    };
  }

  // Laravel validation error
  if (status === 422 && data?.message) {
    const validationErrors = data.errors
      ? Object.values(data.errors).flat().join(' ')
      : '';

    return {
      code: 'VALIDATION_ERROR',
      message: validationErrors || data.message,
      status,
      details: data.errors || {},
    };
  }

  // Generic error with message
  if (data?.message) {
    return {
      code: 'API_ERROR',
      message: data.message,
      status,
    };
  }

  // Fallback for unknown error format
  return {
    code: 'UNKNOWN_ERROR',
    message: `An unexpected error occurred (HTTP ${status})`,
    status,
  };
}

/**
 * Get a user-friendly message for a specific error code.
 *
 * @param {string} code - The error code
 * @returns {string|null} User-friendly message or null if default should be used
 */
export function getUserFriendlyMessage(code) {
  const messages = {
    ITEM_NOT_FOUND: 'Item not found. It may have been deleted.',
    ITEM_ALREADY_REVIEWED: 'This item has already been reviewed by another user.',
    INVALID_REVIEW_ACTION: 'Invalid review action. Please try again.',
    NETWORK_ERROR: 'Unable to connect to the server. Please check your internet connection.',
  };

  return messages[code] || null;
}

/**
 * Format an error for display to the user.
 *
 * @param {Error} error - The error object from axios or fetch
 * @returns {string} Formatted error message ready to display
 */
export function formatErrorForDisplay(error) {
  const parsed = parseApiError(error);
  const friendlyMessage = getUserFriendlyMessage(parsed.code);

  return friendlyMessage || parsed.message;
}
