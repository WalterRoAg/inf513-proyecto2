<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StripeWebhookRequest extends FormRequest
{
    public function rules(): array
    {
        return [];
    }

    public function messages(): array
    {
        return [];
    }

    public function evento(): array
    {
        $secret = (string) config('stripe.webhook_secret');
        abort_if($secret === '', 404);
        $campos = [];
        foreach (explode(',', (string) $this->header('Stripe-Signature')) as $parte) {
            [$nombre, $valor] = array_pad(explode('=', trim($parte), 2), 2, '');
            $campos[$nombre][] = $valor;
        }
        $fecha = $campos['t'][0] ?? '';
        $cuerpo = $this->getContent();
        abort_unless(ctype_digit($fecha) && abs(now()->timestamp - (int) $fecha) <= 300, 400, 'Firma de Stripe inválida.');
        $esperada = hash_hmac('sha256', $fecha.'.'.$cuerpo, $secret);
        abort_unless(collect($campos['v1'] ?? [])->contains(fn (string $firma) => hash_equals($esperada, $firma)),
            400, 'Firma de Stripe inválida.');
        $evento = json_decode($cuerpo, true);
        abort_unless(is_array($evento), 400, 'Evento de Stripe inválido.');

        return $evento;
    }
}
