<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PaymentWebhookRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'string', 'max:255'],
            'order_id' => ['required', 'integer'],
            'status' => ['required', 'string', 'in:success,failed'],
            'payload' => ['nullable', 'array'],
        ];
    }

    public function messages(): array
    {
        return [
            'idempotency_key.required' => 'Idempotency key is required',
            'order_id.required' => 'Order ID is required',
            'status.required' => 'Payment status is required',
            'status.in' => 'Payment status must be either success or failed',
        ];
    }
}
