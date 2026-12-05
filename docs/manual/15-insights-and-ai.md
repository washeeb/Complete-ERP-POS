# 15. Insights, alerts and the AI assistant

## 15.1 What works straight away (no AI needed)

The **Insights** menu works on every installation, offline too. It is ordinary arithmetic on your own sales and stock — nothing is sent anywhere and nothing needs installing.

| Page | What it shows | Who sees it |
|---|---|---|
| **Insights → Insights → Forecast & reorder** | Expected sales of every product for the next 7 and 28 days, days of stock left, the day it runs out, and a suggested order quantity and min/max | Managers (*See insights*) |
| **Insights → Insights → Stock health** | Dead stock (no sale for 90 days), overstock, batches that will expire before they sell, and transfers between branches | Managers |
| **Insights → Customers** | Customer segments (champions, loyal, at risk…), regulars who have stopped coming, products bought together | Company-wide managers |
| **Insights → Insights → Pricing** | Products with a low margin or sold below cost, markdown suggestions, how much each promotion lifted sales | Company-wide managers |
| **Insights → Insights → Cash flow** | Money expected in and out, week by week, for 8 weeks | Company-wide managers |
| **Insights → Insights → Loss prevention** | For each cashier: refunds, refunds without a receipt, discounts, drawer over/short, kitchen voids, and a risk score | Owner, general, finance and branch managers |
| **Insights → Alerts** | A to-do list built every night from all of the above | Managers |

![Insights — forecast and reorder](img/insights-forecast.png)

**How the forecast works (in plain words):** it looks at the last 12 weeks of till sales, gives the most recent weeks the most weight, and adjusts for the day of the week, for **paydays** (the 25th to the 3rd, when shops in Ghana are busier) and for **public holidays** (fixed holidays, Easter and Farmers' Day; Eid dates change each year and show up through your own history). The suggested order covers the supplier's **lead time** (set it on the supplier) plus a week, with a little safety stock.

**Why:** you see trouble — a best-seller running out, yoghurt that will expire, a till with too many refunds — before it costs money.

**Note:** The risk score is a reason to look (receipts, CCTV), never proof. Cashiers with fewer than 20 receipts in the period are listed but not scored.

### Alerts

![The Alerts list](img/insights-alerts.png)

1. Every night at 04:30 the scheduler refreshes the alerts (it must be running — Chapter 4/5). To refresh now: **Insights → Alerts → Refresh now**.
2. For each alert choose **Dealt with** (say what you did) or **Not a problem** (it stays quiet for 30 days).
3. An alert closes by itself when its cause goes away (e.g. the stock arrived).

### Check entries (shortfalls and suspicious entries)

**Insights → Check entries** lists entries that deserve a second look. *Why:* most losses show up first as small things nobody had time to notice: a till short a few cedis, a refund with no receipt, a discount nobody approved.

1. Every morning at 05:15 the checks look at the last 7 days. They need no AI, only the scheduler (Chapter 4/5). To check now, press **Check now**.
2. They look at four areas:
   - **Cash:** till shifts short or over, the same person short three or more times in a month, the drawer opened five times or more without a sale, and money paid out without approval.
   - **Voids, refunds and discounts:** refunds without a receipt, a sale refunded within 30 minutes by the person who rang it up, large discounts, many kitchen voids, and a cashier whose pattern is unusual compared with the others.
   - **Stock:** large adjustments and count differences, stock below zero, and expired batches sold.
   - **Timing and edits:** sales out of hours, journals dated a week or more in the past, many reversals, and documents entered and approved by the same person.
3. Each finding is **a reason to look, not proof**. Open the shift, receipt or document, then mark it **Checked** (a real problem: say what you found or did) or **Fine** (nothing wrong). *Why:* the note tells the next person, and the audit log keeps who looked. A finding about your own entry must be marked by someone else.
4. **What should I look at first?** sends the open findings to ZionEX Business Intelligence (when the AI is on). It ranks them and points out findings that belong together, such as the same person in several areas. Staff names go to a cloud AI as *[Staff 1]* and come back as real names. *Why:* a long list is easier to act on when the most serious item comes first.
5. **The bell:** each morning, everyone who sees the page gets a short summary of what is new (Profile → Notifications → *Entries to check* turns it off). **Ask your business** can answer questions such as *"Any entries to check this week?"*.
6. **Who sees it:** managers whose role includes *See Check entries* (General, Finance and Branch managers by default). Branch managers see their own branches only. Turn someone off with **Who sees this**; the owner and SyncLytics support always see it. *Why:* a finding names staff, so only the people who should act on it should read it.
7. **The limits** (how short a shift must be, how large a discount, how valuable an adjustment, which hours count as night) are in **Setup → Settings → Entry checks**. Set the night hours to when your branches are really closed.

## 15.2 The AI assistant — off unless you switch it on

The owner chose **no cloud AI for now**, so the AI assistant is **off**. Three features need it:

- **Ask your business** (the copilot): questions in plain language, answered from your reports.
- **Scan an invoice** on Supplier bills: a photo or PDF of a supplier invoice fills in the bill form. The AI also
  reads the order number on the invoice. It then matches each line to goods received (that order's deliveries first)
  or to a service confirmed on an order, and puts what matches nothing under *Other charges*. Above the form it lists
  what to look at:
  - the lines read do not add up to the invoice's total;
  - the invoice is already entered;
  - the supplier was not found;
  - the order number is not theirs;
  - some lines matched nothing.

  **Why:** a missed or misread line is caught before the bill is entered, not at month end. Nothing is entered until
  a person presses *Create*.
- **Read with AI** on *Purchasing → Invoices from suppliers* (invoices sent on the supplier portal): the same, using the
  file the supplier sent. **Enter as bill** opens the bill form with the supplier, invoice number and date filled in,
  for when the AI is off. Either way, creating the bill marks the supplier's invoice *entered*, and the supplier sees
  this on their page.
- **Write description (AI)** on a product: a draft text for the online shop.

![Ask your business, with the assistant off](img/copilot.png)

Without AI, *Ask your business* still offers **quick questions** (sales by branch, what will run out, who owes us…) answered straight from the reports.

**How an answer looks.** On the page the assistant is called **ZionEX Business Intelligence**, whichever AI service answers behind it. *Why:* staff need the answer, not the name of the company that rents out the model; the service and model stay in **Setup → Settings → AI** and in the **AI usage log**, where whoever looks after the AI needs them. Each answer offers:

- **What it is doing:** while it works, the page says *Asking ZionEX Business Intelligence…*, then for example *… is reading the sales figures* and *… is putting the answer together*. *Why:* a long wait with nothing moving looks like a fault.
- **A chart:** a table with figures is drawn as bars (or as a line for days, weeks and months). **Show the table** switches to the exact figures and back. *Why:* who is ahead, and by how much, is seen at a glance; the table is one click away for checking.
- **Excel (CSV):** saves the table as a file Excel opens. **Copy:** copies the answer and its tables, ready to paste into Excel (the columns stay apart) or a message.
- **Ask next:** two or three follow-up questions to tap, such as *Compare with October*. *Why:* the next useful question is often the hardest one to think of.
- **The question box** stays at the foot of the window, right against its edge, however long the answers get; on a phone it takes the whole width, with **Ask** and **New chat** under it. While an answer is being prepared, the small progress card sits just above the box, never over its buttons. *Why:* the box is what you use most, so it must never be covered or float over the answers.

You can switch on a **local model**: it runs on your own server, so nothing leaves your network and there is no monthly bill.

### Requirements for a local model

| | Minimum | Better |
|---|---|---|
| Memory (RAM) | 16 GB | 32 GB |
| Disk space | 15 GB free | 30 GB |
| Graphics card | Not required (slower) | NVIDIA with 8 GB or more |

**Why:** the model is a large file held in memory while it answers. On a small server answers take 20–60 seconds; with a graphics card a few seconds.

### Installing Ollama (the program that runs local models)

**On Windows:**

1. Download the installer from **https://ollama.com/download** and run it (Next → Install). It starts by itself and sits next to the clock.
2. Open **Command Prompt** and download the two models (this takes a while, about 5 GB each):
   ```
   ollama pull qwen2.5:7b
   ollama pull qwen2.5vl:7b
   ```
   *Why two:* the first answers questions and writes text; the second reads photos of invoices.
3. Check it works: `ollama run qwen2.5:7b "Say hello"` — it should answer.

**On Ubuntu:**

```
curl -fsSL https://ollama.com/install.sh | sh
ollama pull qwen2.5:7b
ollama pull qwen2.5vl:7b
```

The installer sets Ollama to start with the server.

**Note:** Ollama listens only on the server itself (`127.0.0.1:11434`). Keep it that way: do not open port 11434 in the firewall.

### Switching the assistant on

1. **Setup → Settings → AI**.
2. **AI assistant:** *Local model (Ollama on your server)*.
3. Leave **Ollama address** as `http://127.0.0.1:11434` (Ollama on the same server). If Ollama runs on another computer in your office, put its address here.
4. The model names must match what you downloaded (`qwen2.5:7b` and `qwen2.5vl:7b`).
5. Save, then open **Insights → Ask your business** and ask "Which branch sold most this month?".

**Check:** the answer appears with the table it came from. The question is listed in **Insights → AI usage log**.

### If you later choose Claude (cloud AI)

Only with the owner's decision, because data then leaves your servers:

1. Get an API key from Anthropic (the owner's own account).
2. Put it in the server's `.env` as `ANTHROPIC_API_KEY=...`, then run `php artisan optimize`. *Why `.env`:* keys are never stored in the database or shown on screen.
3. **Setup → Settings → AI:** choose *Claude*, and set **Cloud AI budget per month (USD)**. With a budget of 0 Claude is never used; when the month's budget is spent it stops until the 1st.
4. Keep **Keep personal data on your server** on (recommended): questions about customers or staff are then answered by the local model only (or shown without AI wording if there is none). In every case names, phone numbers and e-mail addresses are replaced by placeholders such as *[Customer 1]* before anything is sent, and put back when the answer arrives.

### If you choose another cloud model (some are free)

Instead of Claude you can use another cloud service. Google Gemini, Groq, OpenRouter (its *free* models) and Mistral have free plans that limit how many questions a minute or a day; OpenAI is paid. Data leaves your servers just as with Claude, so the owner decides.

1. **Get an API key** from the service, signed in with the business's own account:
   - Google Gemini: aistudio.google.com → **Get API key**;
   - Groq: console.groq.com → **API Keys**;
   - OpenRouter: openrouter.ai → **Keys** (choose models ending in *:free*);
   - Mistral: console.mistral.ai → **API Keys**.
2. Put it in the server's `.env` as `AI_CLOUD_API_KEY=...`, then run `php artisan optimize`. *Why `.env`:* keys are never stored in the database or shown on screen.
3. **Setup → Settings → AI:** choose **Another cloud model**, then the **service**. The model and address boxes then show, greyed, what the service uses when they are left empty (for Google Gemini: *gemini-3.8-flash*, which also reads invoice photos). Leave them empty, or copy another exact name from the service's model list. *Why:* services rename and retire models (Google retired *gemini-2.5-flash* on 1 December 2026); the greyed name shows what is used today. For **Other OpenAI-compatible service**, also give its address ending in `/v1`.
4. Keep **Keep personal data on your server** on, as for Claude. Names, phones and e-mails are masked before anything is sent.

**Check:** ask a question in **Insights → Ask your business**; **Insights → AI usage log** shows the service and model that answered.

**When the service is busy:** free plans are sometimes "experiencing high demand". With **Ask a busy AI service again** on (Setup → Settings → AI; on unless you switch it off), the ERP asks again by itself after 2 and then 5 seconds; if it is still busy, a lighter model of the same service answers instead (the usage log shows it). Only when that is busy too does the page say so: ask again a minute later. *Why:* these moments usually pass within seconds, so nobody should have to press Ask again for them. A daily or per-minute **limit** is not waited for (a few seconds do not lift it), but free plans count each model apart, so the lighter model is asked straight away. This matters: the free plan of Google's *gemini-3.8-flash* allows only **20 requests a day**, and one question uses two or three of them. After those, the lighter model answers until the count starts again at 08:00 Ghana time (07:00 from March to early November: midnight in California). A model that does not answer within a minute (it happens when the service is busy) is also handed to the lighter model. Switch the setting off only if you would rather see the busy message at once.

**When the service is slow:** while the answer is worked out, the page and a small card at the bottom right say *Asking ZionEX Business Intelligence…*, so the page keeps waiting instead of giving up after a minute. If the service takes more than about 2½ minutes, the ERP stops asking and shows the figures it has found so far; ask again for the wording.

The usual models (checked 2026-12-04; services retire models, so the boxes show today's greyed):

| Service | Questions | Invoice photos | Lighter model when busy |
|---|---|---|---|
| Google Gemini | gemini-3.8-flash | gemini-3.8-flash | gemini-3.5-flash-lite |
| Groq | openai/gpt-oss-120b | qwen/qwen3.8-27b (a *preview* model: Groq may change it at short notice) | openai/gpt-oss-20b (questions only) |
| OpenRouter (free) | google/gemma-4-31b-it:free | the same | google/gemma-4-26b-a4b-it:free |
| Mistral | mistral-small-latest | the same | ministral-8b-latest |
| OpenAI (paid) | gpt-6-luna | the same | none |

**Note:** the monthly cloud budget applies to Claude only. Free plans cost nothing; with a paid service (e.g. OpenAI) set a spending limit in that service's own account. Invoice scanning with these services reads photos (JPG, PNG), not PDFs.

## 15.3 Using the AI features safely

- **The AI never changes anything.** It reads reports; it cannot post, approve, order or pay. An invoice scan only fills in a form: you check each line against the paper and press **Create**, and the bill then follows the normal approval rules.
- **Answers show their figures.** Every copilot answer comes with the tables it used. If a figure looks wrong, the table shows where it came from.
- **People only see what they may see.** A branch manager's questions use only their branch; money and customer figures for the whole company need a company-wide role.
- **Everything is logged.** *Insights → AI usage log* lists every question, what was sent (as the model saw it, with names masked), the answer and the cost.
- Photos of invoices: the local model reads JPG and PNG photos (not PDFs — take a photo or screenshot). Claude can read PDFs.

## 15.4 Troubleshooting

| Message | What to do |
|---|---|
| *The AI assistant is off* | Switch it on (15.2), or use the quick questions |
| *The local AI model is not reachable* | Start Ollama (Windows: open it from the Start menu; Ubuntu: `sudo systemctl start ollama`) and check the address in Settings → AI |
| *The local AI model answered with an error: model not found* | Download the model named in Settings (`ollama pull <name>`) |
| Answers are very slow | Normal without a graphics card; use a smaller model such as `qwen2.5:3b` (less accurate) |
| *ZionEX Business Intelligence … could not answer that just now* (or *… has reached the number of questions its plan allows*) | Ask again, or later. **Insights → AI usage log** shows the AI service's own message for each failed question |
| *Function call is missing a thought_signature* (before December 2026) | Fixed: install the latest update |
| *This month's cloud AI budget is used up* | Wait for the 1st, raise the budget, or switch to the local model |
| No alerts ever appear | Check the scheduler is running (Chapter 4/5) or press **Refresh now** |
