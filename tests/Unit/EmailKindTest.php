<?php

namespace APP\plugins\generic\ompCollectionManager\tests\Unit;

use APP\plugins\generic\ompCollectionManager\classes\chapterAdmin\EmailKind;
use PHPUnit\Framework\TestCase;

class EmailKindTest extends TestCase
{
    public function testEmailKindInvitationOnlyBeforeAnswer(): void
    {
        $this->assertSame('invitation', EmailKind::for(false, false, false));
        $this->assertSame('message', EmailKind::for(true, false, false));
        $this->assertSame('message', EmailKind::for(false, true, false));
        $this->assertSame('message', EmailKind::for(false, false, true));
    }

    public function testEmailKindCoAuthorKeepsInvitation(): void
    {
        // Judged per author: a co-author without an account keeps the
        // invitation even when the chapter's other author registered.
        $this->assertSame(EmailKind::INVITATION, EmailKind::for(false, false, false));
    }
}
