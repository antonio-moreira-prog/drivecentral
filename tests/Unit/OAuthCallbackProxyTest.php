<?php

use App\Services\Accounts\OAuthCallbackProxy;

$state = 'nFCJD8JVXX2flY3iBV91Gg';

test('forwards only the auth start and the Google callback with the exact state', function (string $line) use ($state) {
    expect(OAuthCallbackProxy::isAllowed($line, $state))->toBeTrue();
})->with([
    'início' => ["GET /auth?state={$state} HTTP/1.1"],
    'callback' => ["GET /?state={$state}&code=4/0AbCd&scope=https://www.googleapis.com/auth/drive.file HTTP/1.1"],
    'negado' => ["GET /?state={$state}&error=access_denied HTTP/1.1"],
]);

test('rejects anything else before it reaches rclone', function (string $line) use ($state) {
    expect(OAuthCallbackProxy::isAllowed($line, $state))->toBeFalse();
})->with([
    'state forjado' => ['GET /?state=forjado&code=abc HTTP/1.1'],
    'sem state' => ['GET /?code=abc HTTP/1.1'],
    'favicon' => ['GET /favicon.ico HTTP/1.1'],
    'outro caminho' => ["GET /admin?state={$state} HTTP/1.1"],
    'POST' => ["POST /?state={$state} HTTP/1.1"],
    'state como array' => ["GET /?state[]={$state} HTTP/1.1"],
    'prefixo do state' => ['GET /?state=nFCJD8JVXX2 HTTP/1.1'],
    'linha inválida' => ['lixo'],
]);

test('an empty expected state never allows anything', function () {
    expect(OAuthCallbackProxy::isAllowed('GET /?state= HTTP/1.1', ''))->toBeFalse();
});
