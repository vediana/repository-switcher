<?php

namespace Vediana\RepositorySwitcher;

final readonly class Criteria
{
    /**
     * @param  list<Filter>  $filters
     * @param  list<Sort>  $sorts
     */
    public function __construct(public array $filters = [], public array $sorts = []) {}
}
