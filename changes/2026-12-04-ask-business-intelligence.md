### Changed
- **Ask your business** speaks as **ZionEX Business Intelligence**: *Asking ZionEX Business Intelligence…* while it works, and its messages no longer name the AI service behind it (Setup → Settings → AI and the AI usage log still do).
### Added
- Ask your business shows what it is doing (*… is reading the sales figures*), draws a chart of each table (bars, or a line by day/week/month; **Show the table** for the figures), saves a table for Excel (CSV), copies an answer, and offers two or three questions to **Ask next**.
### Fixed
- **"Function call is missing a thought_signature"** with Google Gemini 3: the signature Gemini attaches to a report request is now sent back with it.
- A model's **daily limit** (Gemini's free *gemini-3.8-flash*: 20 requests a day) or a model that **hangs** now hands the question to the lighter model straight away, instead of failing; a hang says *took too long* instead of *check the internet connection*.
