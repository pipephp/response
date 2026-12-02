<?php

// Router script for `php -S`: builds a response according to ?case=...
require __DIR__ . '/../../vendor/autoload.php';

use Pipe\Response;

$r = new Response();

switch ($_GET['case'] ?? '') {
    case 'html':
        $r->html('<h1>Hi</h1>', 201)->send($_SERVER['REQUEST_METHOD'] !== 'HEAD');
        break;
    case 'json':
        $r->json(['success' => true])->send();
        break;
    case 'redirect':
        $r->redirect('/login')->send();
        break;
    case 'cookies':
        $r->header('Set-Cookie', 'a=1')->header('Set-Cookie', 'b=2', false)->text('ok')->send();
        break;
    case 'empty':
        $r->noContent()->send();
        break;
    case 'twice':
        $r->text('first')->send();
        try {
            $r->status(500)->text('second')->send();
        } catch (LogicException $e) {
            echo '|LogicException';
        }
        break;
    case 'late':
        echo 'early output';
        try {
            $r->status(500)->text('x')->send();
        } catch (LogicException $e) {
            echo '|LogicException';
        }
        break;
}
