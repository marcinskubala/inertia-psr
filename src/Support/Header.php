<?php

declare(strict_types=1);

namespace MaskuLabs\InertiaPsr\Support;

enum Header: string
{
    case Inertia = 'X-Inertia';
    case ErrorBag = 'X-Inertia-Error-Bag';
    case Location = 'X-Inertia-Location';
    case Redirect = 'X-Inertia-Redirect';
    case Version = 'X-Inertia-Version';
    case PartialComponent = 'X-Inertia-Partial-Component';
    case PartialOnly = 'X-Inertia-Partial-Data';
    case PartialExcept = 'X-Inertia-Partial-Except';
    case Reset = 'X-Inertia-Reset';

    //NEW ONCE
    case InfiniteScrollMergeIntent = 'X-Inertia-Infinite-Scroll-Merge-Intent';
    case ExceptOnceProps = 'X-Inertia-Except-Once-Props';
}
