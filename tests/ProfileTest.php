<?php

declare(strict_types=1);

namespace EduKSX\ConnectorsClient\Tests;

use EduKSX\ConnectorsClient\Profile;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ProfileTest extends TestCase
{
    public function test_escola_profil(): void
    {
        $p = Profile::load('escola-dossier');
        self::assertSame(['login', 'two_factor', 'logout', 'student', 'folder', 'upload', 'delete'], $p->operations());
        self::assertSame('2', $p->contract);
        self::assertSame('X-Escola-Session', $p->headers['session']);
        self::assertSame('/api/v1/students/7/documents/9', $p->path('upload', ['pid' => 7, 'folder_id' => 9]));
        self::assertTrue($p->supportsDryRun('upload'));
        self::assertFalse($p->supportsDryRun('folder'));
        self::assertSame('session_expired', $p->errorCode('upload', 503));
        self::assertSame('login_failed', $p->errorCode('login', 401));
        self::assertSame('provider_error', $p->errorCode('upload', 500));
    }

    public function test_deepsign_profil(): void
    {
        $p = Profile::load('deepsign-signature');
        self::assertSame(['create', 'status', 'signed', 'withdraw', 'delete', 'webhook'], $p->operations());
        self::assertSame('incomplete', $p->errorCode('create', 409));
        self::assertSame('/api/v1/documents/a%2Fb/signed', $p->path('signed', ['document_id' => 'a/b']));
    }

    public function test_fehlender_pfadparameter_und_unbekanntes(): void
    {
        $p = Profile::load('escola-dossier');
        try {
            $p->path('upload', ['pid' => 7]);
            self::fail('Ausnahme erwartet');
        } catch (InvalidArgumentException) {
        }
        $this->expectException(InvalidArgumentException::class);
        Profile::load('../composer');
    }
}
