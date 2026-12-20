<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Tests\Helper;

use HttpSoft\Message\ServerRequest;
use MaskuLabs\InertiaPsr\Helper\RequestHelper;
use MaskuLabs\InertiaPsr\Support\Header;
use PHPUnit\Framework\TestCase;

final class RequestHelperTest extends TestCase
{
    public function test_is_inertia_returns_true_when_inertia_header_is_present(): void
    {
        $request = new ServerRequest()
            ->withHeader(Header::Inertia->value, 'true');

        $this->assertTrue(RequestHelper::isInertia($request));
    }

    public function test_is_inertia_returns_false_when_inertia_header_is_missing(): void
    {
        $request = new ServerRequest();

        $this->assertFalse(RequestHelper::isInertia($request));
    }

    public function test_is_prefetch_recognizes_prefetch_headers(): void
    {
        foreach (['X-Moz', 'Purpose', 'Sec-Purpose'] as $header) {
            $request = new ServerRequest()->withHeader($header, 'Prefetch');
            $this->assertTrue(RequestHelper::isPrefetch($request));
        }
    }

    public function test_is_prefetch_returns_false_for_regular_requests(): void
    {
        $this->assertFalse(RequestHelper::isPrefetch(new ServerRequest()));
        $this->assertFalse(RequestHelper::isPrefetch(new ServerRequest()->withHeader('Purpose', 'other')));
    }

    public function test_is_partial_returns_true_when_partial_component_matches(): void
    {
        $request = new ServerRequest()
            ->withHeader(Header::PartialComponent->value, 'Dashboard');

        $this->assertTrue(RequestHelper::isPartial($request, 'Dashboard'));
    }

    public function test_is_partial_returns_false_when_partial_component_does_not_match(): void
    {
        $request = new ServerRequest()
            ->withHeader(Header::PartialComponent->value, 'Dashboard');

        $this->assertFalse(RequestHelper::isPartial($request, 'Profile'));
    }

    public function test_is_partial_returns_false_when_partial_component_header_is_missing(): void
    {
        $request = new ServerRequest();

        $this->assertFalse(RequestHelper::isPartial($request, 'Dashboard'));
    }

    public function test_parse_props_from_header_returns_null_when_header_is_missing(): void
    {
        $request = new ServerRequest();

        $this->assertNull(RequestHelper::parsePropsFromHeader($request, Header::PartialOnly));
    }

    public function test_parse_props_from_header_returns_single_value(): void
    {
        $request = new ServerRequest()
            ->withHeader(Header::PartialOnly->value, 'auth');

        $this->assertSame(['auth'], RequestHelper::parsePropsFromHeader($request, Header::PartialOnly));
    }

    public function test_parse_props_from_header_returns_multiple_values(): void
    {
        $request = new ServerRequest()
            ->withHeader(Header::PartialOnly->value, 'auth,user,settings');

        $this->assertSame(
            ['auth', 'user', 'settings'],
            RequestHelper::parsePropsFromHeader($request, Header::PartialOnly),
        );
    }

    public function test_parse_props_from_header_filters_out_empty_values(): void
    {
        $request = new ServerRequest()
            ->withHeader(Header::PartialOnly->value, 'auth,,settings,');

        $this->assertSame(
            ['auth', 'settings'],
            RequestHelper::parsePropsFromHeader($request, Header::PartialOnly),
        );
    }

    public function test_parse_props_from_header_returns_null_when_header_contains_only_empty_values(): void
    {
        $request = new ServerRequest()
            ->withHeader(Header::PartialOnly->value, ',,,');

        $this->assertNull(RequestHelper::parsePropsFromHeader($request, Header::PartialOnly));
    }

    public function test_parse_props_from_header_preserves_values_with_spaces(): void
    {
        $request = new ServerRequest()
            ->withHeader(Header::PartialOnly->value, 'auth, user ,settings');

        $this->assertSame(
            ['auth', ' user ', 'settings'],
            RequestHelper::parsePropsFromHeader($request, Header::PartialOnly),
        );
    }

    public function test_parse_props_from_header_can_parse_except_header(): void
    {
        $request = new ServerRequest()
            ->withHeader(Header::PartialExcept->value, 'auth.token,auth.secret');

        $this->assertSame(
            ['auth.token', 'auth.secret'],
            RequestHelper::parsePropsFromHeader($request, Header::PartialExcept),
        );
    }

    public function test_parse_props_from_header_can_parse_reset_header(): void
    {
        $request = new ServerRequest()
            ->withHeader(Header::Reset->value, 'feed.posts,notifications');

        $this->assertSame(
            ['feed.posts', 'notifications'],
            RequestHelper::parsePropsFromHeader($request, Header::Reset),
        );
    }
}
