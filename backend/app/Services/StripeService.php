<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class StripeService
{
    public function modo(): string
    {
        if (config('stripe.mode') !== 'test' || !config('stripe.secret')) {
            return 'simulated';
        }
        abort_unless(str_starts_with((string) config('stripe.secret'), 'sk_test_'), 409,
            'Configure una clave de Stripe Test válida.');

        return 'stripe_test';
    }

    public function cuenta(string $modo): string
    {
        return hash('sha256', $modo === 'simulated' ? 'simulated' : (string) config('stripe.secret'));
    }

    public function cotizar(int $centavos, string $modo, ?string $moneda = null): array
    {
        $moneda = $modo === 'simulated' ? 'bob' : strtolower($moneda ?? (string) config('stripe.currency'));
        $exponente = 2;
        $valor = '1';
        if ($moneda !== 'bob') {
            $exponente = $moneda === 'usd' ? 2 : config('stripe.minor_exponent');
            $valor = (string) config('stripe.rates.'.($moneda === 'usd' ? 'usd' : 'configured'));
        }
        $tasa = preg_match('/\A[0-9]{1,12}(?:\.[0-9]{1,12})?\z/', $valor) ? BigDecimal::of($valor) : null;
        if (!$tasa || $tasa->isLessThanOrEqualTo(0) || !preg_match('/\A[a-z]{3}\z/', $moneda) || !in_array($exponente, [0, 2, 3], true)) {
            throw ValidationException::withMessages(['moneda' => 'Configure una cotización de prueba válida para esta moneda.']);
        }
        $unidades = BigDecimal::of($centavos)->multipliedBy($tasa)->multipliedBy(10 ** $exponente)
            ->dividedBy(100, 0, RoundingMode::HALF_UP);
        if ($unidades->isLessThanOrEqualTo(0) || $unidades->isGreaterThan(PHP_INT_MAX)) {
            throw ValidationException::withMessages(['moneda' => 'El importe convertido está fuera del rango admitido.']);
        }

        return ['moneda_proveedor' => $moneda, 'tasa' => (string) $tasa, 'unidades_proveedor' => $unidades->toInt()];
    }

    public function crear(object $intento): array
    {
        return $this->solicitud('post', '/payment_intents', $intento->id.':crear:'.$intento->moneda_proveedor, [
            'amount' => $intento->unidades_proveedor,
            'currency' => $intento->moneda_proveedor,
            'payment_method_types' => ['card'],
            'confirmation_method' => 'manual',
            'metadata' => ['intento' => $intento->id],
        ]);
    }

    public function consultar(object $intento): array
    {
        return $this->solicitud('get', '/payment_intents/'.$intento->payment_intent_id);
    }

    public function localizar(object $intento): array
    {
        return $this->solicitud('get', '/payment_intents/search', datos: [
            'query' => "metadata['intento']:'".$intento->id."'",
            'limit' => 2,
        ]);
    }

    public function confirmar(object $intento, string $metodo): array
    {
        return $this->solicitud('post', '/payment_intents/'.$intento->payment_intent_id.'/confirm',
            $intento->id.':confirmar', ['payment_method' => $metodo]);
    }

    public function cancelar(object $intento): array
    {
        return $this->solicitud('post', '/payment_intents/'.$intento->payment_intent_id.'/cancel', $intento->id.':cancelar');
    }

    public function simular(object $intento, array $datos): array
    {
        return $datos['ultimos_digitos'] === '0002'
            ? ['estado' => 'FALLIDO', 'mensaje' => 'Tarjeta rechazada por fondos insuficientes (simulación Stripe).']
            : ['estado' => 'CONFIRMADO', 'payment_intent_id' => 'pi_sim_'.substr(hash('sha256', $intento->id), 0, 20)];
    }

    private function solicitud(string $metodo, string $ruta, ?string $clave = null, array $datos = []): array
    {
        $http = Http::withToken((string) config('stripe.secret'))->asForm()->acceptJson()->connectTimeout(3)->timeout(8);
        if ($clave !== null) {
            $http = $http->withHeaders(['Idempotency-Key' => $clave]);
        }
        try {
            $respuesta = $http->{$metodo}('https://api.stripe.com/v1'.$ruta, $datos);

            return ['http' => $respuesta->status(), 'datos' => $respuesta->json() ?? []];
        } catch (ConnectionException) {
            return ['http' => 0, 'datos' => []];
        }
    }
}
