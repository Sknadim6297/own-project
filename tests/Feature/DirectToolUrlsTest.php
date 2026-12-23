<?php

namespace Tests\Feature;

use Tests\TestCase;

class DirectToolUrlsTest extends TestCase
{
    public function test_psychology_tools_use_direct_tool_urls(): void
    {
        $this->assertSame(url('/tools/mood'), route('tools.psychology.mood'));
        $this->assertSame(url('/tools/journal'), route('tools.psychology.journal'));

        $this->get('/tools/psychology/mood')->assertRedirect('/tools/mood');
        $this->get('/tools/psychology/mood/history')->assertRedirect('/tools/mood/history');
        $this->get('/tools/psychology/journal')->assertRedirect('/tools/journal');
        $this->get('/tools/psychology/journal/history')->assertRedirect('/tools/journal/history');
    }

    public function test_pfm_tools_use_direct_tool_urls(): void
    {
        foreach ([
            'money-planner',
            'net-worth',
            'emergency-fund',
            'financial-goal',
            'debt-emi',
            'retirement',
            'inflation',
            'savings-investment',
        ] as $routeKey) {
            $this->assertSame(
                url('/tools/'.$routeKey),
                route('tools.pfm.'.$routeKey)
            );

            $this->get('/tools/pfm/'.$routeKey)
                ->assertRedirect('/tools/'.$routeKey);

            $this->get('/tools/pfm/'.$routeKey.'/history/26')
                ->assertRedirect('/tools/'.$routeKey.'/history/26');
        }
    }
}
