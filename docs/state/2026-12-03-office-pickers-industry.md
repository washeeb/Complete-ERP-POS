## Office product pickers follow the industry in view (branch `office-pickers-industry`, from main)
- Found while moving the classic tests (classic removal part 4): the classic product picker used `IndustryContext::productScope`; 13 search pickers of the new back office and the recipe ingredient picker did not.
- Each now starts from `IndustryContext::productScope(Product::query())` (ingredients: inside its `whereHas`). Till favourites was already narrowed by the branch's industry.
- `OfficePickersIndustryTest`: Grocery in view, 7 pickers offer the grocery product and not the pharmacy one (all 7 failed before the change).
