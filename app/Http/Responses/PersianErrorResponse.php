<?php

namespace App\Http\Responses;

use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class PersianErrorResponse
{
    public function apply(Response $response, Throwable $error): Response
    {
        $status = $response->getStatusCode();
        if ($status < 400) {
            return $response;
        }

        if ($response instanceof JsonResponse) {
            $message = __("http.{$status}");
            if ($message === "http.{$status}") {
                $message = __($status >= 500 ? 'http.5xx' : 'http.4xx');
            }

            $payload = ['message' => $message];
            if ($error instanceof ValidationException) {
                $payload['errors'] = array_map(fn (array $messages): array => array_map(
                    fn (string $text): string => $this->persian($text) ? __($text) : __('http.field'),
                    $messages,
                ), $error->errors());
            } elseif ($status < 500 && $error instanceof HttpExceptionInterface && $this->persian($error->getMessage())) {
                $payload['message'] = __($error->getMessage());
            }

            $response->setData($payload);
        } elseif ($status >= 500 && config('app.debug')) {
            $view = view()->exists("errors.{$status}") ? "errors.{$status}" : 'errors.5xx';
            $response->setContent(view($view)->render());
        }

        return $response;
    }

    private function persian(string $value): bool
    {
        return preg_match('/(?=\p{L})\p{Arabic}/u', __($value)) === 1;
    }
}
