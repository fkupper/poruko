<?php

namespace App\Modules\Mcp\Data;

final readonly class McpActionLogIndexFiltersData
{
    public function __construct(
        public int $perPage = 25,
        public int $page = 1,
    ) {}
}
