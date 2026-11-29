<?php

namespace Tests\Unit;

use App\Modules\Crawler\RobotsParser;
use PHPUnit\Framework\TestCase;

class RobotsParserTest extends TestCase
{
    public function test_consecutive_user_agents_share_one_group(): void
    {
        $robots = new RobotsParser("User-agent: GPTBot\nUser-agent: ClaudeBot\nDisallow: /\n\nUser-agent: *\nAllow: /");

        $this->assertFalse($robots->isAllowed('https://a.test/', 'GPTBot'));
        $this->assertFalse($robots->isAllowed('https://a.test/', 'ClaudeBot'));
        $this->assertTrue($robots->isAllowed('https://a.test/', 'PerplexityBot'));
        $this->assertTrue($robots->hasGroup('gptbot'));
        $this->assertFalse($robots->hasGroup('PerplexityBot'));
    }

    public function test_partial_disallow_does_not_block_homepage(): void
    {
        $robots = new RobotsParser("User-agent: GPTBot\nDisallow: /private\n");

        $this->assertTrue($robots->isAllowed('https://a.test/', 'GPTBot'));
        $this->assertFalse($robots->isAllowed('https://a.test/private/x', 'GPTBot'));
    }

    public function test_longest_match_lets_allow_override_disallow(): void
    {
        $robots = new RobotsParser("User-agent: *\nDisallow: /\nAllow: /blog\n");

        $this->assertFalse($robots->isAllowed('https://a.test/', 'GPTBot'));
        $this->assertTrue($robots->isAllowed('https://a.test/blog/post', 'GPTBot'));
    }

    public function test_specific_group_overrides_wildcard_block(): void
    {
        $robots = new RobotsParser("User-agent: *\nDisallow: /\n\nUser-agent: OAI-SearchBot\nAllow: /\n");

        $this->assertTrue($robots->isAllowed('https://a.test/', 'OAI-SearchBot'));
        $this->assertFalse($robots->isAllowed('https://a.test/', 'GPTBot'));
    }

    public function test_empty_disallow_and_comments_allow_everything(): void
    {
        $robots = new RobotsParser("# comment\nUser-agent: GPTBot # inline\nDisallow:\n");

        $this->assertTrue($robots->isAllowed('https://a.test/anything', 'GPTBot'));
    }
}
