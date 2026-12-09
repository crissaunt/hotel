<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Thrown when a request breaks a hotel operating rule, e.g. checking a guest into a dirty room
 * or closing the day with tills still open. Rendered as a 422 with a message staff can act on.
 */
class FrontOfficeRuleException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(string $message, public readonly array $context = [])
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json(array_filter([
            'message' => $this->getMessage(),
            'context' => $this->context ?: null,
        ]), 422);
    }
}
