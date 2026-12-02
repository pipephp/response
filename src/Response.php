<?php

declare(strict_types=1);

namespace Pipe;

use InvalidArgumentException;
use JsonException;
use LogicException;

/**
 * An HTTP response that is built first and sent exactly once.
 *
 * Every builder method (html, json, redirect, status, header, ...) only changes the
 * response. Nothing is output until send() is called; a second send() throws.
 */
class Response
{
    private static ?Response $instance = null;

    private int $status = 200;
    private string $content = '';

    /** @var array<string, array{name: string, values: list<string>}> keyed by lower-cased name */
    private array $headers = [];

    private bool $sent = false;

    public static function getInstance(): static
    {
        return self::$instance ??= new static();
    }

    /** HTML body with "text/html; charset=UTF-8". */
    public function html(string $content, int $status = 200): self
    {
        return $this->status($status)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->content($content);
    }

    /** Plain-text body with "text/plain; charset=UTF-8". */
    public function text(string $content, int $status = 200): self
    {
        return $this->status($status)
            ->header('Content-Type', 'text/plain; charset=UTF-8')
            ->content($content);
    }

    /**
     * JSON-encoded body with "application/json".
     *
     * @throws JsonException when $data cannot be encoded (e.g. invalid UTF-8)
     */
    public function json(mixed $data, int $status = 200, int $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE): self
    {
        $body = json_encode($data, $flags | JSON_THROW_ON_ERROR);

        return $this->status($status)
            ->header('Content-Type', 'application/json')
            ->content($body);
    }

    /** Redirect to $url with a 3xx status and an empty body. */
    public function redirect(string $url, int $status = 302): self
    {
        if ($status < 300 || $status > 399) {
            throw new InvalidArgumentException("Redirect status must be 3xx, got $status.");
        }

        return $this->status($status)->header('Location', $url)->content('');
    }

    /** Empty response, 204 by default. */
    public function noContent(int $status = 204): self
    {
        return $this->status($status)->removeHeader('Content-Type')->content('');
    }

    public function status(int $code): self
    {
        if ($code < 100 || $code > 599) {
            throw new InvalidArgumentException("Invalid HTTP status code $code.");
        }
        $this->status = $code;

        return $this;
    }

    public function content(string $content): self
    {
        $this->content = $content;

        return $this;
    }

    /**
     * Set a header. With $replace = false the value is added to existing values
     * of the same name (e.g. several Set-Cookie headers).
     */
    public function header(string $name, string $value, bool $replace = true): self
    {
        if (!preg_match('/^[!#$%&\'*+\-.^_`|~0-9A-Za-z]+$/D', $name)) {
            throw new InvalidArgumentException("Invalid header name \"$name\".");
        }
        if (preg_match('/[\r\n\0]/', $value)) {
            throw new InvalidArgumentException("Header value for \"$name\" contains a line break or NUL byte.");
        }

        $key = strtolower($name);
        if ($replace || !isset($this->headers[$key])) {
            $this->headers[$key] = ['name' => $name, 'values' => [$value]];
        } else {
            $this->headers[$key]['values'][] = $value;
        }

        return $this;
    }

    public function removeHeader(string $name): self
    {
        unset($this->headers[strtolower($name)]);

        return $this;
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    /** @return array<string, list<string>> header name => values */
    public function getHeaders(): array
    {
        $out = [];
        foreach ($this->headers as $header) {
            $out[$header['name']] = $header['values'];
        }

        return $out;
    }

    /** First value of a header (case-insensitive name), or null. */
    public function getHeader(string $name): ?string
    {
        return $this->headers[strtolower($name)]['values'][0] ?? null;
    }

    public function isSent(): bool
    {
        return $this->sent;
    }

    /**
     * Send status, headers and body. Pass $withBody = false for HEAD requests.
     * No body is sent for 1xx, 204 and 304 responses.
     *
     * @throws LogicException when the response was already sent, or output already started
     */
    public function send(bool $withBody = true): self
    {
        if ($this->sent) {
            throw new LogicException('The response has already been sent.');
        }
        if (headers_sent($file, $line)) {
            throw new LogicException("Cannot send the response: output already started at $file:$line.");
        }
        $this->sent = true;

        http_response_code($this->status);
        foreach ($this->headers as $header) {
            foreach ($header['values'] as $i => $value) {
                header("{$header['name']}: $value", $i === 0);
            }
        }

        if ($withBody && $this->status >= 200 && $this->status !== 204 && $this->status !== 304) {
            echo $this->content;
        }

        return $this;
    }
}
