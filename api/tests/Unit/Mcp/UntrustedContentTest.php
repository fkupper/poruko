<?php

namespace Tests\Unit\Mcp;

use App\Mcp\Support\UntrustedContent;
use PHPUnit\Framework\TestCase;

class UntrustedContentTest extends TestCase
{
    public function testMarksMemberWrittenFieldsAndLeavesOthersAlone(): void
    {
        $result = UntrustedContent::mark([
            'data' => [
                ['id' => 1, 'description' => 'Groceries', 'source' => 'mcp', 'amount' => 100],
                ['id' => 2, 'suggested_description' => 'Rent', 'raw_data' => ['origin' => 'csv', 'line' => 'x']],
            ],
            'mode' => 'approval_queue',
        ]);

        $this->assertSame('mcp', $result['data'][0]['source']);
        $this->assertSame(100, $result['data'][0]['amount']);
        $this->assertSame('approval_queue', $result['mode']);
        $this->assertSame(
            ['description', 'raw_data', 'suggested_description'],
            $result['_untrusted']['fields'],
        );
        $this->assertSame(UntrustedContent::NOTICE, $result['_untrusted']['notice']);
    }

    public function testNoBlockWhenNothingIsMemberWritten(): void
    {
        $result = UntrustedContent::mark(['data' => ['id' => 1, 'amount' => 5]]);

        $this->assertArrayNotHasKey('_untrusted', $result);
    }

    public function testStripsHiddenCharactersButKeepsVisibleText(): void
    {
        $hidden = "Coffee\u{200B}\u{202E}gnirts\u{2066}\u{0007}\nline two\tok\u{FEFF}";

        $this->assertSame("Coffeegnirts\nline two\tok", UntrustedContent::clean($hidden));
        $this->assertSame('Café ☕ 日本', UntrustedContent::clean('Café ☕ 日本'));
    }

    public function testCapsLength(): void
    {
        $cleaned = UntrustedContent::clean(str_repeat('a', UntrustedContent::MAX_LENGTH + 50));

        $this->assertSame(UntrustedContent::MAX_LENGTH + mb_strlen(' [truncated]'), mb_strlen($cleaned));
        $this->assertStringEndsWith(' [truncated]', $cleaned);
    }
}
