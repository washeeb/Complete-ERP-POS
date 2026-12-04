### Added
- **Setup → Settings → AI → Ask a busy AI service again** (on by default): switch the automatic retry and lighter model off to see the busy message at once.
### Fixed
- **"No answer from the server" on Ask your business** when the AI service took more than a minute. The page now shows *Asking Google Gemini…* (or the service in use) and keeps waiting; after about 2½ minutes the ERP stops asking and shows the figures found so far.
- **Groq and OpenRouter could not answer at all.** Their built-in models had been retired (Groq's Llama 3.3 and Llama 4 Scout, OpenRouter's free Llama 3.3 and Gemma 3). Groq now uses *openai/gpt-oss-120b* (invoice photos: the preview *qwen/qwen3.8-27b*), OpenRouter the free *google/gemma-4-31b-it*. OpenAI moves from *gpt-4o-mini* (shutting down 14 January 2027) to *gpt-6-luna*.
### Changed
- Each cloud service now has a lighter model for busy moments: Groq *openai/gpt-oss-20b* (questions), OpenRouter *google/gemma-4-26b-a4b-it:free*, Mistral *ministral-8b-latest*; Gemini keeps *gemini-3.5-flash-lite*, and invoice photos use a lighter model that reads pictures.
