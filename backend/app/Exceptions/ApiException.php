<?php

namespace App\Exceptions;

use App\Enums\ApiErrorCode;
use Exception;
use Illuminate\Http\JsonResponse;

/**
 * Domain exception for expected API errors.
 *
 * Thrown when a business rule or state conflict occurs.
 * Rendered as a consistent JSON error response.
 */
class ApiException extends Exception
{
    public function __construct(
        public readonly ApiErrorCode $errorCode,
        string $message,
        public readonly int $statusCode = 400,
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }

    /**
     * Render the exception as a JSON response.
     */
    public function render(): JsonResponse
    {
        return response()->json([
            'error' => [
                'code' => $this->errorCode->value,
                'message' => $this->getMessage(),
                'details' => $this->details,
            ],
        ], $this->statusCode);
    }

    /**
     * Named constructors for common error cases.
     */
    public static function itemNotFound(): self
    {
        return new self(
            ApiErrorCode::ITEM_NOT_FOUND,
            'The requested item was not found.',
            404
        );
    }

    public static function itemAlreadyReviewed(): self
    {
        return new self(
            ApiErrorCode::ITEM_ALREADY_REVIEWED,
            'This item has already been reviewed and cannot be reviewed again.',
            409
        );
    }

    public static function invalidReviewAction(): self
    {
        return new self(
            ApiErrorCode::INVALID_REVIEW_ACTION,
            'The review action is invalid.',
            422
        );
    }
}
