<?php

use Pipe\Response;

it("returns the shared instance from response()", function () {
    expect(response())->toBeInstanceOf(Response::class)->toBe(response());
});

describe("building", function () {
    it("does not send anything while building", function () {
        ob_start();
        $r = (new Response())->html("<p>x</p>")->json(["a" => 1])->redirect("/x");
        $out = ob_get_clean();

        expect($out)->toBe("");
        expect($r->isSent())->toBeFalse();
    });

    it("builds an html response", function () {
        $r = (new Response())->html("<h1>Hi</h1>", 201);

        expect($r->getStatus())->toBe(201);
        expect($r->getContent())->toBe("<h1>Hi</h1>");
        expect($r->getHeader("content-type"))->toBe("text/html; charset=UTF-8");
    });

    it("builds a json response", function () {
        $r = (new Response())->json(["ok" => true, "url" => "/a/b", "name" => "Łódź"]);

        expect($r->getContent())->toBe('{"ok":true,"url":"/a/b","name":"Łódź"}');
        expect($r->getHeader("Content-Type"))->toBe("application/json");
    });

    it("throws instead of sending an empty body when JSON encoding fails", function () {
        (new Response())->json(["bad" => "\xB1\x31"]);
    })->throws(JsonException::class);

    it("builds a redirect", function () {
        $r = (new Response())->html("x")->redirect("/login");

        expect($r->getStatus())->toBe(302);
        expect($r->getHeader("Location"))->toBe("/login");
        expect($r->getContent())->toBe("");
    });

    it("rejects a non-3xx redirect status", function () {
        (new Response())->redirect("/x", 200);
    })->throws(InvalidArgumentException::class);

    it("builds an empty response", function () {
        $r = (new Response())->html("x")->noContent();

        expect($r->getStatus())->toBe(204);
        expect($r->getContent())->toBe("");
        expect($r->getHeader("Content-Type"))->toBeNull();
    });

    it("rejects invalid status codes", function (int $code) {
        (new Response())->status($code);
    })->throws(InvalidArgumentException::class)->with([0, 99, 600]);
});

describe("headers", function () {
    it("replaces a header by case-insensitive name", function () {
        $r = (new Response())->header("Content-Type", "text/plain")->header("content-type", "text/csv");
        expect($r->getHeaders())->toBe(["content-type" => ["text/csv"]]);
    });

    it("appends values when replace is false", function () {
        $r = (new Response())->header("Set-Cookie", "a=1")->header("Set-Cookie", "b=2", false);
        expect($r->getHeaders())->toBe(["Set-Cookie" => ["a=1", "b=2"]]);
    });

    it("removes a header", function () {
        $r = (new Response())->header("X-A", "1")->removeHeader("x-a");
        expect($r->getHeaders())->toBe([]);
    });

    it("rejects header injection", function (string $name, string $value) {
        (new Response())->header($name, $value);
    })->throws(InvalidArgumentException::class)->with([
        "CRLF in value" => ["X-A", "1\r\nSet-Cookie: evil=1"],
        "LF in value" => ["X-A", "1\nX: y"],
        "NUL in value" => ["X-A", "1\0"],
        "colon in name" => ["X-A: b", "1"],
        "space in name" => ["X A", "1"],
        "empty name" => ["", "1"],
    ]);
});

describe("sending in-process", function () {
    it("sends the body once", function () {
        $r = (new Response())->text("once");
        ob_start();
        $r->send();
        $out = ob_get_clean();

        expect($out)->toBe("once");
        expect($r->isSent())->toBeTrue();
    });

    it("throws when sent twice", function () {
        $r = (new Response())->text("x");
        ob_start();
        try {
            $r->send();
            $r->send();
        } finally {
            ob_end_clean();
        }
    })->throws(LogicException::class, "already been sent");

    it("omits the body when asked (HEAD)", function () {
        ob_start();
        (new Response())->text("body")->send(false);
        expect(ob_get_clean())->toBe("");
    });

    it("omits the body for 204 and 304", function (int $status) {
        ob_start();
        (new Response())->content("body")->status($status)->send();
        expect(ob_get_clean())->toBe("");
    })->with([204, 304]);
});

describe("over HTTP", function () {
    it("sends status, headers and body", function () {
        [$status, $headers, $body] = http_get("html");

        expect($status)->toBe(201);
        expect($headers["content-type"])->toBe(["text/html; charset=UTF-8"]);
        expect($body)->toBe("<h1>Hi</h1>");
    });

    it("sends JSON", function () {
        [$status, $headers, $body] = http_get("json");

        expect($status)->toBe(200);
        expect($headers["content-type"])->toBe(["application/json"]);
        expect(json_decode($body, true))->toBe(["success" => true]);
    });

    it("sends redirects", function () {
        [$status, $headers, $body] = http_get("redirect");

        expect($status)->toBe(302);
        expect($headers["location"])->toBe(["/login"]);
        expect($body)->toBe("");
    });

    it("sends several values of one header", function () {
        [, $headers] = http_get("cookies");
        expect($headers["set-cookie"])->toBe(["a=1", "b=2"]);
    });

    it("sends an empty 204", function () {
        [$status, , $body] = http_get("empty");
        expect($status)->toBe(204);
        expect($body)->toBe("");
    });

    it("sends no body for HEAD", function () {
        [$status, $headers, $body] = http_get("html", "HEAD");
        expect($status)->toBe(201);
        expect($headers["content-type"])->toBe(["text/html; charset=UTF-8"]);
        expect($body)->toBe("");
    });

    it("sends only the first response when send() is called twice", function () {
        [$status, , $body] = http_get("twice");
        expect($status)->toBe(200);
        expect($body)->toBe("first|LogicException");
    });

    it("refuses to send after output has started", function () {
        [$status, , $body] = http_get("late");
        expect($status)->toBe(200);
        expect($body)->toBe("early output|LogicException");
    });
});
