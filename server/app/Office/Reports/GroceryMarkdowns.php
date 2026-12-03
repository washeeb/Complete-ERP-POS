<?php

namespace App\Office\Reports;

/** GroceryMarkdowns's figures for the new back office, without the classic page around them. */
class GroceryMarkdowns extends BatchesExpiry
{
    use GroceryMarkdownsData;

    public bool $markdownsOnly = true; // without the full batch list
}
