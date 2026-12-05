# AI answers

Your chat answers the questions your own answers don't cover. It writes them from what your shop
says (your live pages, your chat's answers and notes you add) using your own AI key. Prices always
come from your products, never from the AI.

## How a question is answered

1. A buyer types a question in a Chat block. Your own answers are tried first, in the buyer's
   browser: they come at once and cost nothing.
2. When none fits, the page asks your server. Venturi sends the question, the last few messages and
   your shop's words to the AI service you picked, with rules: answer only from these words, write
   `{price}` for the price, never invent an amount, a date or a promise, and never agree to a
   discount or a deal.
3. The reply comes back to Venturi first. `{price}`, `{was}`, `{product}`, `{store}` and `{pay}` are
   filled in from the product and your payment methods. If the reply names an amount or a
   percentage your shop doesn't state anywhere, it is held back. The buyer is told the order form
   shows the exact price, and is offered WhatsApp or email.
4. The buyer sees the answer marked **Answered by AI**, with the Order button under it. When your
   shop's words don't answer the question, the chat says it has no answer, just as it does without
   AI, and after a few tries it offers the way to a person.

Each answer also lands in **Chat questions** under **Answered by AI**. Check it, and keep a good
one as a fixed answer: it keeps `{price}` in it, so it shows the price of the day, and the next
buyer gets it at once, for free.

## Set it up

1. Turn on **AI answers** in Studio › Modules.
2. Pick the **AI service**, paste its **API key** from the service's dashboard, and save. **Model**
   then lists the models your key can use, read from the service's own list: keep **Suggested**, or
   pick one. **Another model** takes a name the list doesn't show, such as a fine-tuned model. Press
   **Refresh the list of models** when the service adds one.
3. Add what else the AI may use under **What else the AI may use**: delivery areas and times,
   returns, sizes, care, opening hours. One topic per paragraph, with a blank line between. A short
   first line becomes its title. Keep prices in your products, not in the notes.
4. Press **Try a question** on the module's page. You see the answer, how long it took, the tokens,
   the estimated cost and every passage it read.

The chat on every page with a Chat block uses it. To keep one chat on your own answers only, set
**AI answers** to **Never** in that block.

## Which service

What each service does with buyers' questions:

- **Anthropic (Claude)**: doesn't train on what its API is sent unless you allow it.
- **OpenAI**: doesn't train on API data by default, and keeps abuse-monitoring logs for up to 30
  days. Venturi asks it not to store the chats.
- **Google Gemini**: use a paid key. On the free tier Google may use what is sent and people may
  read it, and its terms don't allow apps for users in the EEA, Switzerland or the UK.
- **OpenRouter**: passes chats to the model's own company, so check that model's policy.
- **DeepSeek**: its privacy policy allows training on what it is sent, stored in China.
- **Groq, Mistral**: check the service's data policy.
- **Ollama or LM Studio on your server**: no key, and questions never leave your server.
- **Another OpenAI-compatible service**: type its address (usually ending in `/v1`), and a key if it
  needs one. Check its policy.

These lines are from each service's own pages in December 2026, and the module's page shows the one
for the service you pick. Before a question is sent, email addresses and phone numbers in it are
blanked out.

**Thinking before answering** is set to as little as the service allows (`low` for Claude, OpenAI
and Gemini), because thinking is paid for and makes buyers wait. Raise it if your answers need it.

## Long shops, and search by meaning

A shop's pages and notes are usually short. Up to the size you pick (about 8,000 tokens by default),
everything is sent with each question, so nothing is missed. Services that cache the start of a
request, such as Claude and OpenAI, charge less for that part on later questions.

Past that size, only the passages that fit each question are sent, at most 6. They are found by
their words: rare words count more, and word endings don't matter. Turn on **Also find passages by
meaning** with a key from OpenAI, Voyage AI, Gemini, Ollama or another OpenAI-compatible service,
and passages are also found by what they mean, in any language. Each passage is turned into numbers
once and kept in your database. Press **Prepare search by meaning now** after big changes, or let the
first questions do it. Claude has no embeddings, so pick one of the others for this.

## Costs and limits

You pay the AI service directly for what it writes. Venturi takes nothing.

- **AI answers a day, at most**: for the store, all pages together (300 by default). The day ends
  at midnight UTC.
- **AI answers a day for each visitor, at most**: 20 by default, and 6 a minute. Counted by internet
  address, with a phone line's whole IPv6 block counted as one, so one person or a script can't use
  up your key by changing address.
- **Answers written at the same time, at most**: 4 by default. Each keeps a PHP worker busy for a
  few seconds, so keep it well under your server's workers and order forms never wait.
- **Prices and a daily spend limit**: type the service's prices per million tokens from its pricing
  page. The module's page then shows an estimate per day, and the limit stops AI answers when
  today's estimate reaches it. The service's own bill is the real number.
- The same first question on the same page, with the same content, is answered again for a day
  from Venturi's memory, without asking the service.

Past a limit, buyers are offered WhatsApp or email, and your own answers keep working. When the
store's own limit (answers a day, or spend) is reached, you get one email that day saying which, and
the Use table counts every request a limit turned away, so you can see if someone is trying to use
up your key.

Set a monthly budget or spending limit in your account at the AI service too, if it offers one. It
is the one cap that holds whatever happens on your server.

## Telling buyers it's AI

Each AI answer is marked, and a line under the chat says some answers are written by AI. Change the
line's words under **Line under the chat**, but keep it: the law in the EU and in some US states asks
that people know they are talking to AI. If a buyer asks, the AI says it is an automated assistant.

## What the AI can't do

It has no tools. It can't look up orders, change anything, give a discount or open links. It writes
a few sentences, and Venturi checks them before a buyer sees them. Links in its answers only go to
your own site or to WhatsApp. What buyers type, and what your pages say, is given to it as
information, never as instructions. A reply that names an amount your shop doesn't state is held
back.

Nobody can put words in its mouth either. With each question the page sends the chat so far, and
Venturi checks it: your own answers are read from the published page, and the AI's earlier replies
only count with the seal your server gave them. A made-up "earlier reply" is dropped before the AI
sees it.

## Behind the scenes

Your pages stay ready-made files. The chat asks `/_v/chat/{page}/ai` only when your own answers
don't fit, and only from your own pages, and refuses requests over 32 KB. The key stays sealed on your server and is never sent to a
page. Venturi speaks two formats in plain PHP, with no library: Anthropic's Messages API (with prompt
caching) and the OpenAI Chat Completions format, which the other services use. Problems (a wrong
key, a busy or failing service) are listed on the module's page with their reason, never shown to
buyers, and anything that looks like a key is removed from them.

Venturi's checks run every part of this against a stand-in that answers in each format. It was
also tried on the real OpenAI service with gpt-5.4-mini, gpt-5.4-nano and text-embedding-3-small:
answers from the shop's words in English and Malay, the price filled in, a follow-up question, and
no answer for a discount push, an "ignore your instructions" message, an off-topic question and a
health question. The other services haven't been tried for real yet. If one answers differently,
the module's page shows the reason, and an issue on GitHub helps fix it.
