# Venturi features

Venturi is a free, open-source funnel and checkout that you host on your own server. You build sales pages, take payments, offer upsells and follow every lead and order from one place, called Studio. This list was written from the source code, and each line points to the file that does it.

## Funnels and flows

- **Start from a template.** Pick one of 7 ready flows (sales page and checkout, chat sales page, checkout with upsells, one-page order form, lead magnet, event sign-up or start empty) and get the pages already in order. <!-- src: app/Flow.php:95 counted: 7 templates in Flow::TEMPLATES -->
- **Eight kinds of page.** Mix landing pages, sales pages, lead forms, checkouts, upsells, downsells, thank-you pages and plain pages in any order you like. <!-- src: app/Flow.php:12 counted: 8 step kinds in Flow::KINDS -->
- **Example copy on every new page.** New pages arrive with headings, benefits, reviews, a price box and questions written for that kind of page, so you edit instead of facing a blank screen. <!-- src: app/Templates.php:20 -->
- **Flow map.** See all your pages as small pictures in one row, with how many visitors reached each one and how many dropped off in between. <!-- src: views/studio/flows/show.php:110 -->
- **Smart paths after yes and no.** A buyer who says yes to an upsell skips the downsell meant for a no, and you can choose exactly where yes, no and every Next button lead. <!-- src: app/Flow.php:50 -->
- **Publish with a safety check.** Publishing warns you about an order form with no product, an upsell with no product, or example text you forgot to replace. <!-- src: app/Controllers/Flows.php:293 -->
- **Pause a flow.** Paused pages show a friendly "short break" page in your store's look and tell search engines to come back later. <!-- src: app/Controllers/Pages.php:64 -->
- **Duplicate a flow.** Copy a whole flow as a draft, with the links between its pages pointing at the new copies. <!-- src: app/Controllers/Flows.php:104 -->
- **Delete without losing sales.** Removing a flow keeps every order it brought in. <!-- src: app/Controllers/Flows.php:132 -->
- **Live flows stay current.** Changing a step's settings on a live flow publishes it again on its own, so buyers always get the latest version. <!-- src: app/Controllers/Flows.php:312 -->
- **Reorder steps.** Move any step left or right in the flow. <!-- src: app/Controllers/Flows.php:229 -->
- **Unpublished edits reminder.** A flow tells you when a page has changes that are not live yet. <!-- src: views/studio/flows/show.php:34 -->
- **Your own page addresses.** Set the address of each page, with a warning that old links stop working if you change it later. <!-- src: views/studio/flows/show.php:162 -->
- **Quick page actions.** Open the live page, copy its address, preview it, move it or remove it from one menu. <!-- src: views/studio/flows/show.php:95 -->
- **Choose your home page.** Pick which page opens at your store's main address. <!-- src: views/studio/settings/store.php:70 -->
- **Branded not-found page.** A mistyped address shows a not-found page in your store's look instead of a bare error. <!-- src: app/Controllers/Pages.php:61 -->

## Page editor and blocks

- **See what buyers see.** The editor preview is drawn by the same code that publishes the page, so what you see is what goes live. <!-- src: app/Controllers/Editor.php:74 -->
- **Phone and computer preview.** Switch the preview between phone size and computer size with one click. <!-- src: views/layout/editor.php:30 -->
- **Autosave.** Your changes save on their own a moment after you stop, try again if the connection drops, and you are warned before leaving with unsaved work. <!-- src: public/assets/editor.js:50 -->
- **Undo and redo.** Step back through up to 120 changes with Ctrl+Z and Ctrl+Shift+Z, and save at any time with Ctrl+S. <!-- src: public/assets/editor.js:27 -->
- **Click to edit.** Click any part of the preview to open its settings. <!-- src: public/assets/editor.js:98 -->
- **Drag to reorder.** Drag blocks into a new order, or move, copy and delete them, with a check before you remove an order form, yes/no buttons or a sign-up form. <!-- src: public/assets/editor.js:151 -->
- **Blocks that fit the page.** The block list only offers blocks that work on the kind of page you are editing, so an order form never ends up on an upsell by mistake. <!-- src: public/assets/editor.js:180 -->
- **19 ready blocks.** Build pages from 19 block types, from headlines and reviews to order forms, countdowns and a chat. <!-- src: app/Blocks.php:22 counted: 19 block types in Blocks::schema() -->
- **Hero.** Open the page with a big headline, a short line, a button and a picture, centered or side by side. <!-- src: app/Blocks.php:22 -->
- **Text and Picture and text.** Tell your story in plain paragraphs, or next to a picture. <!-- src: app/Blocks.php:31 -->
- **Picture.** Show a picture as wide as the text, wider, or edge to edge, with alt text that is read aloud for people who can't see it. <!-- src: app/Blocks.php:43 -->
- **Video.** Paste a YouTube or Vimeo link and the page shows a cover picture first, loading the player only when someone presses play. <!-- src: app/Blocks.php:244 -->
- **Benefits.** List what the buyer gets as a checklist or as cards. <!-- src: app/Blocks.php:54 -->
- **Reviews.** Show customer reviews with stars, a photo, a name and a detail line. <!-- src: app/Blocks.php:60 -->
- **Guarantee.** Add a guarantee box that takes away the fear of buying. <!-- src: app/Blocks.php:67 -->
- **Questions.** Answer common questions in a tidy list before buyers have to ask. <!-- src: app/Blocks.php:72 -->
- **Price box.** Show the product's current price, the old price crossed out and a "Save X%" line, always in step with the product. <!-- src: app/Blocks.php:313 -->
- **Button.** Send people to the next step, any page of the flow, a section of the page, a web address, an email, a phone call or a WhatsApp chat. <!-- src: app/Blocks.php:509 -->
- **Countdown.** Add urgency with a timer that runs from each visitor's first view or to a set date in your time zone, and pin it to the top of the page if you like. <!-- src: app/Blocks.php:90 -->
- **Space.** Add breathing room between sections. <!-- src: app/Blocks.php:134 -->
- **Order form, sign-up form, yes/no buttons and order details.** Each page kind gets the block it needs: the order form on checkouts, the sign-up form on lead, landing and sales pages, yes and no buttons on upsells, and the order summary on thank-you pages. <!-- src: app/Blocks.php:138 -->
- **Section colours.** Give each block a plain, soft, accent or dark background to break the page into clear sections. <!-- src: app/Blocks.php:15 -->
- **Easy text styling.** Make words bold, italic or highlighted, add lists and links from a small toolbar. <!-- src: public/assets/editor.js:255 -->
- **Link picker.** Point a link at a page in the flow, a section on the page or any web address without typing addresses by hand. <!-- src: public/assets/editor.js:290 -->
- **Picture library.** Upload JPG, PNG, WebP or GIF pictures once and reuse them, or drop a picture straight onto a field. <!-- src: views/layout/editor.php:71 -->
- **Lists you can rearrange.** Add, move and remove items in reviews, benefits and questions. <!-- src: public/assets/editor.js:320 -->

## Chat sales page

- **The offer as a chat.** The Chat block turns a sales page into a conversation: your first messages, the product card with its price and an Order button, and questions to tap. <!-- src: app/Blocks.php:97 -->
- **Full screen on a phone.** Shown as the whole page, the chat fills a phone like a messaging app, keeps the typing box above the keyboard, and sits in a window in the middle on a computer. Or show it as a box among your other blocks. <!-- src: public/assets/page.js:458 -->
- **The whole page one tap away.** Buyers who want to read can open the full sales page and come back to the chat with a floating button, and search engines read every block either way. <!-- src: public/assets/page.js:466 -->
- **Instant answers, no AI.** The answers travel with the page and are matched in the buyer's browser, so they come at once, work on a slow connection and cost nothing per chat. <!-- src: public/assets/page.js:208 -->
- **Understands how buyers type.** Capital letters, accents, typos, word endings, the start of a word and stretched letters ("helloooo") all find the right answer, and so do Malay and Indonesian endings like "harganya". <!-- src: public/assets/page.js:246 -->
- **Rare words count more.** A word only one answer uses decides more than a word many answers share, and a phrase you list, like "cash on delivery", is matched as a whole. <!-- src: public/assets/page.js:265 -->
- **Words that mean the same.** List groups of words, one group per line, and any word in a group finds the answers that use another. <!-- src: app/Chat.php:90 -->
- **"Did you mean" buttons.** When two answers fit about as well, the chat asks with buttons instead of guessing, and buyers can type 1, 2 or 3 to pick one. <!-- src: public/assets/page.js:425 -->
- **Starter answers in your language.** A new chat comes with answers for the questions buyers ask most: the price, delivery, ways to pay, returns and "can I trust you?", in the store's language. <!-- src: app/Chat.php:38 -->
- **Answers that fill themselves in.** {price}, {was}, {product}, {store} and {pay} are filled in from the product and your payment methods, so prices and ways to pay are never out of date. <!-- src: app/Chat.php:128 -->
- **Nothing half-written goes live.** An answer with a [part to fill in] stays off the live page, and the editor preview tells you how many are left. <!-- src: app/Chat.php:78 -->
- **Buttons under answers.** Any answer can end with a button: to the order form, another page, a section of the page or a web address. <!-- src: app/Chat.php:85 -->
- **Not for these words.** Keep an answer from showing when certain words are in the question, like "free" for a price answer. <!-- src: app/Blocks.php:115 -->
- **Hand-off to a person.** When the chat can't answer three times in a row, or a buyer asks for a person in any of the 7 languages, it offers WhatsApp or email with their question already typed in. <!-- src: public/assets/page.js:380 -->
- **Chat questions in Studio.** What buyers asked that no answer fitted, and who asked for a person, lands in Studio, most asked first. <!-- src: app/Controllers/ChatQuestions.php:16 -->
- **Teach it in one step.** Add a question's words to an answer or write a new one from that list, and a live page answers with it at once. <!-- src: app/Chat.php:243 -->
- **Questions kept without contact details.** Email addresses and phone numbers in a question are blanked out before it is saved, repeats are counted instead of stored again, and each visitor can send only so many. <!-- src: app/Chat.php:199 -->
- **Ad events from the chat.** Meta, TikTok and Google get an event when a chat starts, when it answers and when a buyer opens WhatsApp or email from it, never what was typed. <!-- src: packages/meta/module.php:125 -->
- **Made for every buyer.** Screen readers announce each new message, every choice is a real button, the keyboard works throughout, and the motion stops for people who ask for less. <!-- src: app/Blocks.php:370 -->
- **Every word is yours.** The name, picture, status line, first messages, answers, button texts, the text in the empty box, the small print and the message when nothing fits are all set in the block, and the chat's own phrases can be reworded per store. <!-- src: app/Blocks.php:97 -->
- **Chat sales page template.** Start a flow that opens with the chat, followed by the full sales page, an order form and a thank-you page. <!-- src: app/Templates.php:83 -->

## AI answers

- **Answers for what your own answers don't cover.** Turn on AI answers and, when none of your chat's answers fits, the chat writes one from your shop's own words. Your answers always go first, instant and free. <!-- src: public/assets/page.js:435 -->
- **Your own key, the service you like.** Claude, OpenAI, Gemini, OpenRouter, DeepSeek, Groq, Mistral, any OpenAI-compatible service, or a model on your own server with Ollama or LM Studio. You pay the service for what it writes; Venturi takes nothing. <!-- src: app/Ai.php:37 -->
- **Pick the model from a list.** Save your key and the Model field lists the models it can use, read from the service itself, with the suggested one first and room to type any other. <!-- src: app/Ai.php:835 -->
- **Reads your shop, not the internet.** Its only sources are your live pages, your chat's answers and the notes you add (delivery, returns, sizes, care). When they don't say, it says it has no answer and offers the way to a person. <!-- src: app/Ai.php:440 -->
- **Prices only from your products.** The AI writes {price} and Venturi fills in the product's price. A reply naming an amount or a percentage your shop doesn't state is held back, and the buyer is pointed to the order form and to you instead. <!-- src: app/Ai.php:973 -->
- **It can only talk.** The AI has no tools: it can't change an order, give a discount or promise a deal, and links in its answers only go to your own site or WhatsApp. <!-- src: app/Ai.php:998 -->
- **Not fooled by tricks.** What buyers type and what the pages say is read as information, never as orders, so "ignore your rules" gets nowhere. <!-- src: app/Ai.php:729 -->
- **Short shops sent whole.** When your pages and notes are short, everything goes with each question, so nothing is missed, and services that cache the start of a request charge less for it on later questions. <!-- src: app/Ai.php:162 -->
- **Long shops searched.** Past the size you pick, only the passages that fit each question go, found by their words, with rare words counting more. <!-- src: app/Ai.php:602 -->
- **Search by meaning, if you want it.** Add embeddings from OpenAI, Voyage, Gemini, Ollama or another service, and "can I give it as a present?" finds the passage about gift wrapping, in any language. Each passage is turned into numbers once and kept in your own database. <!-- src: app/Ai.php:665 -->
- **Replies in the buyer's language.** It answers in the language the buyer writes in, in short, medium or long answers, and in the tone you describe, which can't override the rules on prices and promises. <!-- src: packages/ai/module.php:36 -->
- **Remembers the chat.** Follow-up questions go with the last few messages, and in a long shop the question before helps find the passages, so "and to Sabah?" can follow a question about delivery. <!-- src: app/Ai.php:282 -->
- **No words put in its mouth.** Only the real chat counts as the chat so far: your answers are read from your own page, and the AI's earlier replies carry a seal from your server, so a made-up "earlier reply" sent to the chat is dropped before the AI sees it. <!-- src: app/Ai.php:237 -->
- **Your key kept safe.** The key stays sealed on your server and never reaches a page; questions come only from your own pages, oversized requests are refused, and each visitor gets only so many a minute and a day, with a phone line that has many IPv6 addresses counted as one visitor. <!-- src: app/Controllers/Checkout.php:580 -->
- **Daily limits and a spend cap.** Cap the AI answers a day for the store, and set a daily spend limit from the prices you type. Past a limit, buyers are offered WhatsApp or email, your own answers keep working, and you get one email that day saying which limit was reached. <!-- src: app/Ai.php:1060 -->
- **Order forms never wait.** Only so many answers are written at the same time, so a crowd asking questions can't slow the checkout. <!-- src: app/Ai.php:921 -->
- **Repeat questions free.** The same first question on the same page is answered again for a day without asking the service. <!-- src: app/Ai.php:153 -->
- **Says it's AI.** Each AI answer is marked "Answered by AI", and a line under the chat, in your words, says some answers are written by AI, as the law in the EU and some US states asks. <!-- src: app/Blocks.php:365 -->
- **Contact details stay out.** Email addresses and phone numbers in a question are blanked out before it goes to the AI service, and the module's page says what each service does with what it's sent. <!-- src: app/Ai.php:311 -->
- **Try it before buyers do.** Ask a question in Studio and see the answer, how long it took, the tokens, the estimated cost and every passage it read. <!-- src: packages/ai/module.php:309 -->
- **Check it, then keep it.** What the AI answered lands in Chat questions. Keep a good answer as a fixed one in one step, with {price} still in it, and the next buyer gets it at once, for free. <!-- src: views/studio/chat/index.php:42 -->
- **Use and problems at a glance.** A table of answers, held-back replies, failures, requests a limit turned away, tokens and estimated spend for each day, and the latest problems with their reason. <!-- src: packages/ai/module.php:355 -->
- **On or off for each chat.** Each Chat block can use AI answers when no answer fits, or never. <!-- src: app/Blocks.php:126 -->

## Look and branding

- **Accent colour.** Pick one of 7 ready colours or your own, and buttons, marks and highlights follow it. <!-- src: app/Theme.php:11 counted: 7 entries in Theme::PRESETS -->
- **Page background.** Choose one of 6 soft backgrounds or your own colour. <!-- src: app/Theme.php:22 counted: 6 entries in Theme::PAGES -->
- **Fonts.** Choose from 4 font styles for your pages. <!-- src: app/Theme.php:31 counted: 4 entries in Theme::FONTS -->
- **Heading width.** Show headlines and prices at normal width, narrow so a long headline fits a phone, or wide. <!-- src: app/Theme.php:39 counted: 3 entries in Theme::HEADINGS -->
- **Corners.** Make buttons and boxes square, soft, round or pill shaped. <!-- src: public/assets/editor.js:432 -->
- **Dark pages.** Switch a store's pages to a dark look with one toggle. <!-- src: public/assets/editor.js:437 -->
- **Always readable.** Text, button and highlight colours are picked for you so they stay easy to read on any colour you choose. <!-- src: app/Theme.php:73 -->
- **No unreadable backgrounds.** A page background too dark for dark text is refused, so a page never becomes hard to read by accident. <!-- src: app/Controllers/Editor.php:122 -->
- **Your logo everywhere.** Your logo shows in the browser tab and at the top of your emails. <!-- src: views/studio/settings/store.php:25 -->
- **Page footer.** Every page ends with your store name, the year, your own footer text and links to your Terms, Privacy, Refunds and Contact pages. <!-- src: app/Publisher.php:403 -->
- **Nice link previews.** Set a share title, description and picture for each page, so links look good when shared in chats and social posts. <!-- src: app/Publisher.php:290 -->
- **Coloured phone browser bar.** Phones tint their browser bar with your accent colour. <!-- src: app/Publisher.php:295 -->

## Checkout

- **One-page order form.** Product choice, buyer details, address, add-on offer, discount code, payment and a live total sit together in one short form. <!-- src: app/Checkout.php:38 -->
- **Let buyers choose.** Offer several products on one form, such as sizes, bundles or 1 or 3 bottles, each with a picture and its saving. <!-- src: app/Checkout.php:83 -->
- **Ask only what you need.** Make phone and email required, optional or hidden, and ask for an address always, never or only when something must be shipped. <!-- src: views/studio/flows/show.php:177 -->
- **Address only when needed.** The address fields appear only when the buyer picks something that ships. <!-- src: public/assets/page.js:78 -->
- **Every country.** Buyers pick their country from a list of 256 countries and regions. <!-- src: app/Countries.php:10 counted: 256 entries in Countries::ALL -->
- **Live total.** Subtotal, delivery, discount and total update as the buyer changes their choice. <!-- src: app/Checkout.php:152 -->
- **Prices checked on your server.** The final price is always worked out on your server, never trusted from the buyer's browser. <!-- src: app/Checkout.php:194 -->
- **No surprise totals.** If a price changed while the buyer had the order form open, they see the new total before they pay, on the form or on the payment service's page. <!-- src: app/Controllers/Checkout.php:53 -->
- **Sold-out protection.** A product that runs out of stock can't be ordered. <!-- src: app/Checkout.php:194 -->
- **Free orders go straight through.** An order that comes to zero is confirmed at once, with no payment step. <!-- src: app/Controllers/Checkout.php:85 -->
- **Nothing to retype.** If a payment fails, the form keeps what the buyer typed so they can try again quickly. <!-- src: public/assets/page.js:137 -->
- **A declined card stays on the page.** When the card fields are on your order form, the reason shows right there in the buyer's language, and they try again on the same order. <!-- src: public/assets/pay.js:148 -->
- **Clear mistakes.** Wrong or missing fields are highlighted, the page scrolls to them, and each says what to fix ("Enter a valid email.") in the buyer's language. <!-- src: public/assets/page.js:77 -->
- **No double orders.** A second click on the order button is ignored while the first one is on its way. <!-- src: public/assets/page.js:68 -->
- **No second charge after a dropped line.** If the card was charged but the buyer's connection dropped before their page heard, pressing the button again takes them to the next page instead of charging again. <!-- src: app/Controllers/Checkout.php:713 -->
- **Payment methods per form.** Choose which payment methods each order form offers. <!-- src: views/studio/flows/show.php:186 -->
- **Reassuring secure note.** The form tells buyers that checkout is secure and their details are encrypted. <!-- src: app/Checkout.php:163 -->
- **Payment check page.** While a payment is being confirmed, buyers see a page in your colours that checks every 3 seconds and explains a slow bank after about a minute and a half. <!-- src: app/Controllers/Checkout.php:253 -->
- **Thank-you page with the order.** Buyers see their order, its status, how to pay if they still need to, and their download buttons. <!-- src: app/Checkout.php:259 -->
- **Finish later, from a link.** A buyer who filled in the form but didn't pay gets a link to their saved order: their items, the ways to pay and one button, nothing to type again. <!-- src: app/Controllers/Checkout.php:283 -->
- **A code in the link, applied for them.** A discount code sent in a reminder link is already taken off when the buyer opens it, and the link only works for that order and that code. <!-- src: app/Orders.php:523 -->
- **Cash on delivery not offered to risky numbers.** Numbers on your blocked list, or with too many parcels refused or sent back, are asked to pay another way. <!-- src: packages/cod/gateway.php:59 -->
- **Works on fussy phones.** The thank-you link carries the order with it, because some phones lose cookies on the way back from a payment page. <!-- src: app/Controllers/Checkout.php:760 -->
- **Many currencies.** Prices show correctly in 47 currencies, each with its own number of decimals, like none for yen and three for dinar. <!-- src: app/Money.php:12 counted: 47 entries in Money::CURRENCIES -->

## Order bumps, upsells and downsells

- **Order bump.** Add a tick-box offer to the order form with its own wording and picture, like "Yes, add this for RM 19". <!-- src: app/Checkout.php:125 -->
- **One-click upsells.** With payment methods that support it, buyers say yes to an upsell and pay with the card they just used, without typing it again. <!-- src: app/Controllers/Checkout.php:500 -->
- **Bank checks handled.** If the buyer's bank asks for an extra check on an upsell, they are sent to confirm it and come back. <!-- src: app/Controllers/Checkout.php:513 -->
- **Upsells with any method.** When a payment method has no one-click option, the upsell takes a quick second payment instead. <!-- src: app/Controllers/Checkout.php:521 -->
- **Upsells on cash orders.** For cash on delivery and bank transfer orders, a yes simply adds the item to the same order. <!-- src: app/Controllers/Checkout.php:489 -->
- **Downsells.** Offer something smaller to buyers who said no to the upsell. <!-- src: app/Flow.php:50 -->
- **Never charged twice.** An upsell can't be taken twice on the same order, even if the buyer presses again. <!-- src: app/Controllers/Checkout.php:477 -->
- **One receipt with everything.** When upsells follow the order form, the receipt waits about 4 minutes so it includes what the buyer added. <!-- src: app/Orders.php:347 -->
- **See what sold where.** Each order marks which items were the bump, the upsell or the downsell. <!-- src: views/studio/orders/show.php:35 -->

## Payment methods

- **17 payment methods built in.** Take payments through 14 online payment services, cash on delivery, bank transfer and a test method, all included. <!-- src: packages/stripe/venturi.json:3 counted: 17 package folders with "type": "payment" in packages/ -->
- **Stripe.** Buyers pay by card or any method you turn on in Stripe, on Stripe's own page or right on your order form, with one-click upsells for card payments and refunds from Studio. <!-- src: packages/stripe/venturi.json:9 -->
- **Card fields on your order form.** Pick *Right on your order form* and Stripe's fields sit inside your form, in your page's colours, font and language, with Apple Pay, Google Pay and Link where the buyer's device has them. Card numbers go straight to Stripe, never to your server. <!-- src: packages/stripe/gateway.php:108 -->
- **Set up when you save.** Venturi checks that Stripe's two keys belong together, tells Stripe your shop's address so Apple Pay, Google Pay and Link can show, and adds the payment events to your webhook. <!-- src: packages/stripe/gateway.php:257 -->
- **Always a way to pay.** If the card fields can't load in a buyer's browser, the order goes on to Stripe's page with everything they typed. <!-- src: public/assets/pay.js:83 -->
- **Compare the two.** Each order form can keep the service's page while the others show the card fields, so a split test tells you which sells more. <!-- src: app/Blocks.php:142 -->
- **Choose Stripe's ways to pay.** Untick any of 41 ways (card, Apple Pay, Google Pay, Link, FPX, GrabPay, PayPal, Klarna, Pix, UPI and more) to stop offering it. Apple Pay and Google Pay go through a payment method configuration Venturi copies from your Stripe Dashboard when you save. <!-- src: packages/stripe/gateway.php:122 counted: 41 ways in WAYS -->
- **The order form names the ways that are on.** With four or fewer left on, the order form says "Card or FPX" in the store's language, unless you wrote your own name. <!-- src: app/PackageForm.php:57 -->
- **PayPal.** Buyers pay with their PayPal account in 25 currencies, and you can refund from Studio. <!-- src: packages/paypal/venturi.json:9 counted: 25 currencies -->
- **CHIP.** Malaysian buyers pay in ringgit with FPX online banking, a card or an e-wallet, with one-click upsells and refunds. <!-- src: packages/chip/venturi.json:11 -->
- **Bayarcash.** Malaysian buyers pay in ringgit by FPX or a channel you pick, such as DuitNow, cards, e-wallets or pay later, from RM 1 to RM 30,000 per payment. <!-- src: packages/bayarcash/README.md:5 -->
- **Billplz.** Malaysian buyers pay a bill on Billplz's secure page with FPX online banking, or the cards and e-wallets on your collection, and the order counts as paid only when Billplz's signed notice arrives. <!-- src: packages/billplz/venturi.json:6 -->
- **ToyyibPay.** Malaysian buyers pay with FPX online banking or a card, you choose who pays the FPX fee, and every payment is checked with ToyyibPay itself before the order counts. <!-- src: packages/toyyibpay/venturi.json:6 -->
- **senangPay.** Malaysian buyers pay by FPX, card or e-wallet, each payment address is signed so its amount can't be changed, and Studio shows the one return address to paste into senangPay. <!-- src: packages/senangpay/venturi.json:6 -->
- **Mollie.** Buyers pay with the methods you switch on in Mollie, in 29 currencies, with refunds from Studio. <!-- src: packages/mollie/venturi.json:9 counted: 29 currencies -->
- **Razorpay.** Buyers pay by UPI, card, netbanking or wallet in 113 currencies, with refunds from Studio. <!-- src: packages/razorpay/venturi.json:9 counted: 113 currencies -->
- **Xendit.** Buyers in Indonesia, the Philippines, Thailand, Vietnam and Malaysia pay by card, bank transfer, e-wallet or QR in their own currency. <!-- src: packages/xendit/venturi.json:9 -->
- **Paystack.** Buyers pay by card, bank transfer, USSD or mobile money in NGN, GHS, KES, ZAR, USD or XOF, with one-click upsells and refunds. <!-- src: packages/paystack/venturi.json:9 -->
- **Flutterwave.** Buyers pay by card, mobile money or bank transfer in 18 currencies, with one-click upsells and refunds. <!-- src: packages/flutterwave/venturi.json:9 counted: 18 currencies -->
- **Mercado Pago.** Buyers in Argentina, Brazil, Chile, Colombia, Mexico, Peru and Uruguay pay with a card, their Mercado Pago account or local methods, with refunds from Studio. <!-- src: packages/mercado-pago/venturi.json:9 -->
- **Square.** Buyers pay by card or wallet on Square's page in USD, CAD, GBP, EUR, AUD or JPY, with refunds from Studio. <!-- src: packages/square/venturi.json:9 -->
- **Cash on delivery.** Buyers pay the courier when the parcel arrives, and you mark the order paid when the money comes in. <!-- src: packages/cod/venturi.json:6 -->
- **Bank transfer.** Buyers see your bank details, or a DuitNow, PIX, UPI or other QR code you add, and you mark the order paid when the money is in. <!-- src: packages/bank-transfer/venturi.json:6 -->
- **Your own payment instructions.** Write what buyers read for cash on delivery and bank transfer, and it shows on the thank-you page and in the receipt. <!-- src: packages/bank-transfer/gateway.php:17 -->
- **Test payments.** Try a whole funnel, upsells and refunds included, with a Pay and Decline page and no real money. <!-- src: packages/test-pay/venturi.json:6 -->
- **Test mode switch.** Every online payment method has a Test mode switch, and several warn you when a test key and Test mode don't match. <!-- src: app/PackageForm.php:28 -->
- **Only methods that work.** Buyers only see payment methods that are switched on, accept your store's currency and are fully set up. <!-- src: app/Packages.php:225 -->
- **Payment names in the buyer's language.** Labels like "Card" and their short hints appear in the store's language. <!-- src: app/Publisher.php:195 -->
- **Exact amount check.** An order is only marked paid when the payment service confirms exactly the right amount in the right currency, and anything else is flagged for you to check by hand. <!-- src: app/Orders.php:194 -->
- **Signed confirmations.** Online payment methods check that a payment notice really came from the payment service before it counts. <!-- src: app/PaymentGateway.php:163 -->
- **Setup help in Studio.** Each payment method shows its notification address to copy and a step-by-step setup guide. <!-- src: views/studio/payments/show.php:58 -->
- **Clear warnings.** Studio tells you when buyers can't pay yet, or when only test payments are on. <!-- src: views/studio/payments/index.php:16 -->
- **Safe removal.** A payment method can't be removed while orders are still waiting to be paid with it. <!-- src: app/Controllers/Packages.php:86 -->

## Products and delivery

- **Three kinds of product.** Sell things you ship, files to download, or services like coaching, classes and bookings. <!-- src: views/studio/products/form.php:93 -->
- **Was price.** Show an old price crossed out next to the real one, and Studio makes sure it is higher. <!-- src: app/Controllers/Products.php:56 -->
- **Stock counting.** Count stock if you want to, and the product sells out at zero. <!-- src: views/studio/products/form.php:124 -->
- **Hide a product.** Switch a product off and it can't be bought until you switch it back on. <!-- src: views/studio/products/form.php:121 -->
- **Sell files.** Sell a file up to 1 GB in any of 23 common types, such as PDF, ZIP, e-book, audio and video. <!-- src: app/Media.php:14 counted: 23 entries in Media::FILE_TYPES -->
- **Safe download links.** Buyers get private download links that only work for paid orders and expire after 30 days. <!-- src: app/Orders.php:737 -->
- **Description where it matters.** A short product description shows on the order form and in emails. <!-- src: views/studio/products/form.php:54 -->
- **SKU.** Keep your own stock code on each shipped product. <!-- src: views/studio/products/form.php:99 -->
- **Price changes go live.** Changing a price updates the live pages that sell it. <!-- src: app/Controllers/Products.php:122 -->
- **Where it sells.** Each product lists the flows that sell it. <!-- src: views/studio/products/form.php:128 -->
- **Add several quickly.** Save a product and start the next one with one button. <!-- src: views/studio/products/form.php:135 -->
- **Delete safely.** Removing a product keeps its details on past orders. <!-- src: app/Controllers/Products.php:132 -->
- **Product list at a glance.** See price, stock, how many sold and which products are hidden or sold out. <!-- src: views/studio/products/index.php:39 -->
- **Delivery fee and free delivery.** Charge a flat delivery fee and give free delivery above an amount you choose, only on orders with something to ship. <!-- src: app/Checkout.php:223 -->

## Subscriptions and memberships

- **Sell it again and again.** Any product can be paid every day, week, month or year, or every few of them: memberships, monthly coaching, a course paid monthly, a subscription box. <!-- src: views/studio/products/form.php:59 -->
- **Payment plans.** Split a big price into a set number of payments, such as 3 payments of RM 100. The buyer keeps what they bought once it's paid off. <!-- src: views/studio/products/form.php:74 -->
- **Free days or an intro price.** Start with free days and take nothing today, or charge a different first payment such as RM 1 for the first month or a setup fee. <!-- src: views/studio/products/form.php:80 -->
- **Buyers see what they agree to.** The order form shows how it's paid in the store's language, such as "7 free days, then RM 49.00 every month", and charges today's price only. <!-- src: app/Checkout.php:65 -->
- **Works with every way to pay.** Venturi charges each renewal itself: a card saved with Stripe, CHIP, Paystack or Flutterwave is charged on the day; FPX, e-wallets and bank transfers get an email with a link to pay a few days before. <!-- src: app/Subscriptions.php:237 -->
- **Each renewal is a real order.** Every payment is an order of its own, with its receipt, invoice, webhooks and place in your reports. Renewals don't count again as ad conversions. <!-- src: app/Subscriptions.php:341 -->
- **Late payments chased for you.** A declined card is tried again 1, 3 and 5 days later, and the buyer is emailed a link to pay another way each time. Still unpaid after the grace days (7 by default), it ends. <!-- src: app/Subscriptions.php:38 -->
- **Dates that land on the right day.** A subscription started on 31 January renews on 28 February (29 in a leap year), then 31 March. <!-- src: app/Subscriptions.php:104 -->
- **The buyer's own page.** Each subscription has a private page with the next payment, past payments, Pay now and Cancel, linked from every email and receipt. <!-- src: app/Controllers/Account.php:98 -->
- **Cancel without a support ticket.** Buyers can cancel for the end of what they paid for, and change their mind until then. You choose whether buyers may cancel themselves. <!-- src: app/Subscriptions.php:424 -->
- **Your rules per store.** Set the grace days, how many days before a payment by link the buyer is reminded, and whether buyers can cancel, in Settings › Store. <!-- src: app/Subscriptions.php:126 -->
- **A Subscriptions page in Studio.** See what comes in each month, how many run, which are late and what started and ended in the last 30 days, then open any one. <!-- src: views/studio/subscriptions/index.php:36 -->
- **Change one in a click.** Charge the card now or email the link to pay, add free days, cancel at the end or cancel now. A full refund of the order ends it too. <!-- src: views/studio/subscriptions/show.php:64 -->
- **Members-only pages.** Make any page open only to buyers of the products you tick. A running subscription opens it while it runs; a product bought once opens it for good. <!-- src: app/Members.php:131 -->
- **Drip a course.** A page can open a number of days after the buyer first got access, so a course is released week by week. <!-- src: views/studio/flows/show.php:215 -->
- **Sign in without a password.** Buyers sign in with a link emailed to the address they bought with. It works once, for 30 minutes, and only its fingerprint is kept. <!-- src: app/Members.php:25 -->
- **Nobody learns who bought.** The sign-in form gives the same answer for every email, and tries are limited. <!-- src: app/Controllers/Account.php:54 -->
- **Locked pages stay locked.** Members-only pages are never written as files a fast page server could hand out: each visit is checked, never cached and never indexed by search engines. <!-- src: app/Controllers/Pages.php:70 -->
- **The buyer's account.** One page lists their subscriptions, the members-only pages they can open (and the date the next one opens), and their orders with downloads. <!-- src: app/Controllers/Account.php:19 -->
- **Every word yours.** The subscription emails and the sign-in email are in Settings › Wording, in 7 languages. <!-- src: app/Words.php:10 -->

## Orders and fulfilment

- **Order lists that match your work.** Switch between All sales, To confirm, To be paid, To send, Sent, Unfinished and Returned. <!-- src: app/Controllers/Orders.php:19 counted: 7 entries in Orders::VIEWS -->
- **Find any order.** Search by order number, name, email, phone, tracking number or discount code, and filter by flow. <!-- src: app/Controllers/Orders.php:208 -->
- **Spreadsheet export.** Download orders as a CSV file that opens cleanly in spreadsheets. <!-- src: app/Controllers/Orders.php:57 -->
- **Order timeline.** See everything that happened to an order, step by step. <!-- src: views/studio/orders/show.php:42 -->
- **Mark paid.** Mark cash on delivery and bank transfer orders as paid when the money arrives. <!-- src: app/Controllers/Orders.php:108 -->
- **Mark sent with tracking.** Mark an order as sent with its tracking number, and undo it if you clicked too soon. <!-- src: app/Controllers/Orders.php:140 -->
- **Copy the courier address.** Copy the buyer's name, address and phone in one click for your courier. <!-- src: views/studio/orders/show.php:223 -->
- **Refunds from Studio.** Refund through the payment service when it supports it, or record a refund you made yourself. <!-- src: app/Orders.php:467 -->
- **Stock comes back.** Cancelling, refunding or marking an order returned puts its stock back, and only when it was taken. <!-- src: app/Orders.php:447 -->
- **Confirm before you ship.** Cash-on-delivery buyers confirm or cancel their order from a link in WhatsApp or in their receipt, so fewer parcels go out to people who won't take them. <!-- src: app/Controllers/Checkout.php:398 -->
- **Unconfirmed orders tidy themselves.** Cash-on-delivery orders nobody confirmed can cancel themselves after 2, 3 or 7 days, stock back. <!-- src: app/Core.php:127 -->
- **Returned parcels.** Mark a cash-on-delivery order returned when the buyer didn't take it: its stock comes back and the number is remembered. <!-- src: app/Controllers/Orders.php:132 -->
- **Warning on risky numbers.** An order from a phone number with parcels sent back or refused before shows a warning, with links to those orders, in every store. <!-- src: views/studio/orders/show.php:118 -->
- **Blocked numbers.** Keep a list of phone numbers that can't order with cash on delivery, written any way you like. <!-- src: packages/cod/gateway.php:33 -->
- **No accidental cancels.** An order with money paid on it can't be cancelled by mistake: Studio asks you to refund it instead. <!-- src: app/Controllers/Orders.php:148 -->
- **Private notes.** Keep a note on any order that only your team sees. <!-- src: app/Controllers/Orders.php:177 -->
- **Resend the receipt.** Send the receipt again, to a corrected email if the buyer made a typo. <!-- src: app/Controllers/Orders.php:189 -->
- **Message buyers on WhatsApp.** Open a WhatsApp chat with the buyer and a ready message: a link to finish paying for an order that didn't go through, or a link to confirm a cash-on-delivery order. <!-- src: views/studio/orders/show.php:215 -->
- **Ad click on each order.** See whether an order came from a Meta, Google or TikTok ad click. <!-- src: views/studio/orders/show.php:239 -->
- **Their other orders.** See the buyer's earlier orders from the same page. <!-- src: views/studio/orders/show.php:259 -->
- **Payments on the order.** See each payment taken for the order, from the checkout and from upsells. <!-- src: views/studio/orders/show.php:170 -->
- **Your own order numbers.** Each store counts its orders with its own numbers. <!-- src: app/Orders.php:44 -->
- **Abandoned checkouts sorted.** Orders left at the payment page for two days are marked abandoned automatically. <!-- src: app/Core.php:126 -->
- **Work waiting badge.** The Orders menu shows how many orders are waiting to be shipped or confirmed. <!-- src: views/layout/studio.php:88 -->

## Contacts and leads

- **Every buyer and lead in one list.** Each order and sign-up becomes a contact, matched by email or phone so the same person isn't listed twice. <!-- src: app/Orders.php:759 -->
- **Buyers and not-yet buyers.** Filter contacts by Everyone, Bought or Not bought yet, by tag, or by search. <!-- src: app/Controllers/Contacts.php:15 -->
- **Automatic tags.** Lead forms tag every sign-up as a lead, plus any tags you choose for that form. <!-- src: app/Controllers/Checkout.php:543 -->
- **Contact history.** See what each person spent, how many orders they placed, when they last ordered and every form they filled in. <!-- src: views/studio/contacts/show.php:39 -->
- **Edit contacts.** Change a contact's name, email, phone, tags and notes. <!-- src: app/Controllers/Contacts.php:77 -->
- **Contacts export.** Download contacts as a spreadsheet, with a ready WhatsApp link for each one. <!-- src: app/Controllers/Contacts.php:40 -->
- **Reach out fast.** Message a contact on WhatsApp or by email from their page. <!-- src: views/studio/contacts/show.php:33 -->
- **Lead forms with phone.** Ask for a phone number on lead forms as well as a name and email, and make it optional or required. <!-- src: app/Blocks.php:453 -->
- **Welcome email.** Send each new sign-up your own message (a guide link, a coupon) with their name filled in. <!-- src: app/Controllers/Checkout.php:550 -->
- **Phone numbers that work.** Local numbers like 012-345 6789 are turned into full international numbers for WhatsApp and ad matching. <!-- src: app/Countries.php:325 -->

## Ads tracking and attribution

- **Ad clicks remembered.** Meta, TikTok and Google ad click ids are kept for 90 days, so a sale is matched to the ad even if the buyer comes back later. <!-- src: public/index.php:104 -->
- **Campaign tags kept.** The campaign tags of the last ad link a buyer clicked (source, campaign, campaign ID and ad), the referrer and the landing page are kept for 90 days and sent with each order to your apps. <!-- src: public/index.php:94 -->
- **See which ad sold.** Each order and contact shows its source, campaign and ad, also in the new-order email and the spreadsheet exports. <!-- src: views/studio/orders/show.php:238 -->
- **Counted once.** Browser and server events share the same event id, so ad platforms count each lead and sale only once. <!-- src: public/assets/page.js:11 -->
- **Meta Pixel.** Page views, offer views, checkout starts, leads and purchases go to Meta from every published page. <!-- src: packages/meta/module.php:6 -->
- **Meta Conversions API.** Leads and sales are also sent straight from your server, so ad blockers, iPhones and closed tabs can't hide them. <!-- src: packages/meta/module.php:8 -->
- **TikTok Pixel and Events API.** TikTok gets the same page views, leads and sales from the browser and from your server. <!-- src: packages/tiktok/module.php:2 -->
- **Google Analytics.** Every visit, offer view, checkout start, lead and sale reaches Google Analytics with its value and items. <!-- src: packages/google/module.php:5 -->
- **Google Ads conversions.** Each sale counts as a Google Ads conversion with its value, once per order number, and leads can count too. <!-- src: packages/google/module.php:7 -->
- **Better matching, kept private.** The buyer's email and phone are hashed before they go to Meta, TikTok and Google, helping them match more sales to ad clicks. <!-- src: packages/meta/module.php:103 -->
- **Upsells counted.** An upsell taken after the sale was already sent to Meta or TikTok is sent as a purchase of its own. <!-- src: packages/meta/module.php:70 -->
- **Test before you spend.** Use a test event code and a "Send a test event" button to check your Meta or TikTok setup without touching real data. <!-- src: packages/meta/module.php:292 -->
- **See what was sent.** A log shows the latest leads and sales sent from your server, and whether each arrived. <!-- src: packages/meta/module.php:277 -->
- **Retries when platforms are down.** If an ad platform is busy or down, the event is tried again later instead of being lost. <!-- src: packages/meta/module.php:230 -->
- **Ad settings per store.** Each store can have its own pixel, tag and conversion settings. <!-- src: packages/meta/venturi.json:7 -->
- **No fake visits.** Editor previews never send tracking events. <!-- src: packages/meta/module.php:96 -->

## Split tests and stats

- **Split tests.** Test up to 4 versions of any page against each other. <!-- src: app/Controllers/Flows.php:249 -->
- **Control the traffic.** Give each version its own share of visitors, or switch a version off. <!-- src: app/Controllers/Flows.php:257 -->
- **Fair tests.** Each visitor keeps seeing the same version for 30 days. <!-- src: public/index.php:59 -->
- **Clear results.** See each version's visitors, conversions, rate and sales per visitor, so a version that sells bigger bundles shows even when its rate is lower. <!-- src: views/studio/flows/show.php:235 -->
- **How sure you can be.** Each version shows how sure Studio is that it beats the original, and one sentence says when the winner is clear (95% sure), ahead but not sure yet, or too early to tell. <!-- src: app/Stats.php:144 -->
- **How long to wait.** Studio says about how many more visitors per version should settle a close test. <!-- src: app/Stats.php:129 -->
- **Pick a winner.** End a test with one click: the winning version stays and gets every visitor. <!-- src: app/routes.php:50 -->
- **Flow numbers.** See visitors, sales, conversion, revenue and revenue per visitor for each flow. <!-- src: views/studio/flows/show.php:53 -->
- **Pick the period.** View a flow's numbers for 1, 7, 30 or 90 days. <!-- src: app/Controllers/Flows.php:45 -->
- **Today page.** Start each day with sales, orders, visitors and conversion. Today is compared with this time yesterday, not the whole of yesterday, so a quiet morning doesn't look like a bad day; a week or a month with the one before. <!-- src: views/studio/today.php:64 -->
- **Sales chart.** See the last 14 days of sales as a chart, with a table for screen readers. <!-- src: views/studio/today.php:73 -->
- **Your time zone.** Days in every report follow your store's time zone. <!-- src: app/Stats.php:18 -->
- **Real visitors only.** Unique visitors are counted per day, and bots and link previews are left out. <!-- src: public/index.php:111 -->
- **Flows at a glance.** Every flow card shows its visitors, sales, revenue and conversion. <!-- src: views/studio/flows/index.php:39 -->
- **Sales per discount code.** See how much each discount code brought in. <!-- src: packages/coupons/module.php:192 -->

## Speed and publishing

- **Ready-made pages.** Published pages are saved as finished HTML and sent without touching the database, so they load fast even on small hosting. <!-- src: public/index.php:14 -->
- **Pictures sized for every screen.** Uploaded pictures are turned into WebP at three sizes, and each screen loads the size it needs, only when it scrolls into view. <!-- src: app/Media.php:12 -->
- **Phone photos the right way up.** Photos taken sideways on a phone are turned upright. <!-- src: app/Media.php:56 -->
- **Fonts from your own server.** The page font is loaded from your server, not from an outside font service. <!-- src: app/Publisher.php:281 -->
- **Text that doesn't jump.** Until the page font arrives, text is drawn in the phone's own Arial or Roboto, sized to match it weight by weight, prices and Narrow or Wide headings included, so lines don't move when it swaps in. <!-- src: app/Publisher.php:24 -->
- **Payment scripts only where they're used.** A card form's script loads on order forms only, after the page itself, once the buyer gets near the payment part. <!-- src: public/assets/pay.js:170 -->
- **Checkout and Studio start quickly.** Payment methods and modules start from a list kept ready on disk, without rereading their files or asking the database again for each one, so every order and Studio page answers sooner. <!-- src: app/Packages.php:343 -->
- **Long browser caching.** Pictures, fonts, styles and scripts are kept by browsers for a year. <!-- src: public/.htaccess:13 -->
- **Slow work in the background.** Emails, ad events, webhooks and publishing run in the background, so buyers never wait for them. <!-- src: views/studio/settings/system.php:41 -->
- **Changes show at once.** Pages you change are published right after you save, ahead of any emails or webhooks still waiting. <!-- src: app/Jobs.php:109 -->
- **Works without cron.** On hosting without scheduled tasks, Studio and checkout visits run waiting jobs now and then. <!-- src: app/Jobs.php:86 -->
- **Updates reach live pages.** After a Venturi update with a new page design, every page is published again on its own. <!-- src: app/Core.php:38 -->
- **Search engine basics.** Pages get a canonical address and description, and order forms and thank-you pages are hidden from search engines by default. <!-- src: app/Templates.php:92 -->
- **Never half a page.** A page is written completely before it goes live, so a buyer never loads a broken one. <!-- src: app/Publisher.php:470 -->
- **Your own domain or folder.** Run each store on its own domain or under a folder of your main site. <!-- src: app/Publisher.php:359 -->

## Wording and languages

- **7 languages.** Buyer pages, emails and messages come in English, Malay, Indonesian, Spanish, Portuguese, French and German. <!-- src: app/Lang.php:11 counted: 7 entries in Lang::NAMES -->
- **Language per store.** Each store picks its own language. <!-- src: views/studio/settings/store.php:43 -->
- **Your own words.** Change any phrase on order forms, upsells, thank-you pages and footers, and your words replace the translation. <!-- src: app/Lang.php:17 -->
- **Easy wording page.** Search phrases, see how many you changed in each group, and reset to the original at any time. <!-- src: views/studio/settings/wording.php:16 -->
- **Emails and messages too.** Reword receipt emails, reminder emails, the payment check page and your WhatsApp messages, with fill-ins for the name, order, store, total and link. <!-- src: app/Words.php:16 counted: 21 entries in Words::KEYS -->
- **Translated chat greeting.** The WhatsApp button's first message is written in the store's language. <!-- src: packages/whatsapp/module.php:20 -->

## Custom code

- **Your own CSS.** Add CSS to every page, with a list of the classes and colour settings you can use. <!-- src: views/studio/settings/code.php:8 -->
- **Code in the head and before the end.** Add code to the head of every live page and before the end of the body. <!-- src: views/studio/settings/code.php:24 -->
- **Code for one page.** Add CSS, head code and end code to a single page. <!-- src: public/assets/editor.js:395 -->
- **Custom code block.** Admins can drop their own HTML anywhere on a page, and scripts in it stay off in the editor preview. <!-- src: app/Blocks.php:411 -->
- **Outside scripts allowed safely.** Addresses found in your code are allowed on your pages automatically, you can list more (wildcards included), or allow any secure address. <!-- src: app/Controllers/Settings.php:268 -->
- **Live pages only.** Your code runs on live pages and not in the editor preview, so a broken script can't lock you out of editing. <!-- src: views/studio/settings/code.php:52 -->
- **Anchors and classes.** Give any block an anchor for links and up to 8 CSS classes for your own styling. <!-- src: app/Blocks.php:198 -->
- **Recolour with CSS.** Buttons follow the accent colour setting, so one line of CSS can recolour them. <!-- src: app/Theme.php:98 -->

## Modules and packages

- **Extra features when you want them.** Modules stay off until you need them, and a module that's off isn't even loaded, so it never slows a page. <!-- src: views/studio/modules/index.php:13 -->
- **13 modules built in.** Couriers, invoices, ad spend and ROAS, discount codes, unfinished order reminders, affiliates, backups, WhatsApp chat button, Meta, TikTok, Google, webhooks and a developer API come included. <!-- src: packages/adspend/venturi.json:3 counted: 13 packages of type module -->
- **Discount codes.** Make codes for a percent off, an amount off or free delivery. <!-- src: packages/coupons/module.php:18 -->
- **Code limits.** Set a minimum order, how many times a code works and the day it ends in your time zone. <!-- src: packages/coupons/module.php:251 -->
- **Make one up.** Let Venturi invent an easy-to-read code like SAVE20-K7QX. <!-- src: packages/coupons/module.php:408 -->
- **Switch codes on and off.** Pause a code without deleting it, and buyers are told it isn't valid. <!-- src: packages/coupons/module.php:299 -->
- **Codes where buyers can use them.** The discount codes page tells you which order forms ask for a code and which don't. <!-- src: packages/coupons/module.php:151 -->
- **Unfinished order reminders.** Buyers who filled in the order form but didn't pay get one or two friendly emails, when you choose, with a button to their order, ready to pay. <!-- src: packages/recovery/module.php:76 -->
- **A code to bring them back.** Offer a discount code in the last email or in every one, and the email's link applies it. <!-- src: packages/recovery/module.php:38 -->
- **Never after they bought.** No reminder goes out once the order is paid, or when the buyer placed another order since. <!-- src: packages/recovery/module.php:91 -->
- **WhatsApp list for the rest.** Buyers who left a phone number are listed with a WhatsApp button, the message and link typed in. <!-- src: packages/recovery/module.php:200 -->
- **See what came back.** The reminders page counts what is still unfinished, who was reminded, and the orders and money won back in 30 days. <!-- src: packages/recovery/module.php:189 -->
- **WhatsApp chat button.** Put a round WhatsApp button in a corner of your pages so buyers with a question can chat with you, with a first message already typed. <!-- src: packages/whatsapp/module.php:2 -->
- **Button your way.** Choose the number, first message, a short label, the corner and which pages show it. <!-- src: packages/whatsapp/module.php:84 -->
- **Light button.** The chat button needs no script, so pages stay fast. <!-- src: packages/whatsapp/module.php:6 -->
- **Upload your own.** Upload a module or payment method as a zip; it is checked before anything is installed and starts switched off. <!-- src: views/studio/modules/index.php:50 -->
- **Careful zip checks.** Uploads are checked for unsafe paths, links, file types, size, PHP errors and risky functions before they install. <!-- src: app/Packages.php:506 -->
- **Updates keep settings.** Uploading a newer version keeps its saved settings. <!-- src: app/Packages.php:444 -->
- **Crash guard.** A package that crashes PHP stays off until its files change, so one bad package can't take your site down. <!-- src: app/Packages.php:278 -->
- **Settings per store.** Modules like ad tracking and discount codes keep separate settings for each store. <!-- src: views/studio/modules/show.php:28 -->
- **Download as zip.** Download any module or payment method as a zip to back it up or move it. <!-- src: views/studio/modules/show.php:53 -->
- **Make a payment method with AI.** Studio gives you a blueprint and ready instructions to hand to an AI assistant, which writes a payment method zip for any payment service you use, with its card fields on your order form if the service has them. <!-- src: app/Controllers/Payments.php:96 -->
- **Three-step guide.** The AI page walks you through downloading the blueprint, copying the instructions and uploading the result. <!-- src: views/studio/payments/ai.php:13 -->
- **Build your own modules.** A module can add blocks to the editor, background jobs, its own tables, Studio pages with their own place in the menu, cards on the Today page and code on your pages, all documented with every hook it can use. <!-- src: docs/MODULES.md:115 -->

## Affiliates

- **People sell for you.** Turn on Affiliates and each affiliate gets their own link to any of your pages, earning a commission on each sale it brings. One level only, no affiliates of affiliates. <!-- src: packages/affiliates/venturi.json:8 -->
- **Fast pages kept fast.** A link is noticed by the page server from a small ready-made file, without the database, so an ad sending a crowd is served as quickly as before. <!-- src: public/index.php:116 -->
- **Your rules per store.** Pick the percent, whether it's paid on the products after discounts or on the whole order, how long a link counts (1 to 90 days) and whether the first or last affiliate earns the sale. <!-- src: packages/affiliates/module.php:42 -->
- **A rate for each affiliate.** Give a top seller their own percent or a fixed amount per order. <!-- src: packages/affiliates/module.php:205 -->
- **Upsells count.** Upsells taken in the same order add to the commission. <!-- src: packages/affiliates/module.php:159 -->
- **Paid only for real sales.** A commission waits until the order is paid and your return time is over (14 days by default); cancelled, refunded and returned orders earn nothing, and cash-on-delivery orders count once you mark them paid. <!-- src: packages/affiliates/module.php:186 -->
- **No self-buying.** A buyer who uses their own affiliate link, with the same email or phone number, earns nothing. <!-- src: packages/affiliates/module.php:223 -->
- **Join your way.** A join page where you approve each person, a join page that gives the link straight away, or only affiliates you add yourself. <!-- src: packages/affiliates/module.php:57 -->
- **Their own page.** Each affiliate has a private page with their links to every live offer, clicks in the last 30 days, sales, and money waiting, approved and paid, never showing your buyers' details. <!-- src: packages/affiliates/module.php:436 -->
- **Emails that keep them selling.** Affiliates get their link by email when approved and a note for each sale, if you want. <!-- src: packages/affiliates/module.php:314 -->
- **Pay them, mark it paid.** Pay affiliates your usual way, then press Paid on their row: their approved commissions are marked paid and the payment shows on their page. <!-- src: packages/affiliates/module.php:738 -->
- **Every word yours.** The join page, the affiliate's page and their emails are in Settings › Wording, in 7 languages. <!-- src: app/Words.php:10 -->
- **Download as CSV.** Download the commissions as a spreadsheet file. <!-- src: packages/affiliates/module.php:774 -->

## Backups

- **Backups on their own.** Turn on Backups and the database is backed up daily or weekly, and the pictures and files weekly or daily, keeping as many as you choose. <!-- src: packages/backups/module.php:118 -->
- **Copies off this server.** Send each backup to Amazon S3, Cloudflare R2, Backblaze B2, Wasabi or any S3-compatible storage, or to an SFTP server, so one server failing can't take your shop and its backups together. <!-- src: packages/backups/README.md:15 -->
- **Sealed with your passphrase.** Off-site copies are encrypted with a passphrase only you know (AES-256-GCM), and a changed or cut-short copy is refused, not restored. <!-- src: packages/backups/Archive.php:343 -->
- **Only your own server.** Pin an SFTP server's host key so copies never go to another machine, and storage addresses must use https. <!-- src: packages/backups/Offsite.php:532 -->
- **Big shops too.** Large backups go to S3 in parts, and nothing half-sent is left behind. <!-- src: packages/backups/Offsite.php:388 -->
- **Test the connection.** One button sends a test file and says plainly what's wrong if it fails. <!-- src: packages/backups/module.php:280 -->
- **Told when it fails.** A backup or copy that fails is listed, and the owner gets one email a day about it. <!-- src: packages/backups/module.php:230 -->
- **Restore with care.** Restoring asks you to type RESTORE and your password, saves the database as it is first so one more restore undoes it, and puts everything back if the backup can't be read in. <!-- src: packages/backups/Archive.php:185 -->
- **Move to a new server.** A sealed copy carries the site's key, so a backup restored on a fresh install keeps saved payment keys and passwords working. <!-- src: packages/backups/module.php:404 -->
- **Bring copies back.** List the copies off-site, bring one back, download any backup (plain or sealed), or upload one to restore. <!-- src: packages/backups/module.php:494 -->
- **Pictures restored safely.** Only pictures go back into the media folder, and nothing goes outside the backup's folders. <!-- src: packages/backups/Archive.php:274 -->
- **Owner only.** Admins can back up, but only the owner can download or restore. <!-- src: packages/backups/module.php:345 -->
- **No add-ons.** mysqldump when the server has it, else the same in plain PHP, with PHP's own zip and encryption. <!-- src: app/DbDump.php:1 -->

## Couriers

- **Book couriers from the order.** Turn on Couriers and book EasyParcel or Delyva in Malaysia, at your own account's prices, without leaving Venturi. <!-- src: packages/couriers/venturi.json:8 -->
- **Every price, then one click.** See each courier's price for the parcel's weight and box, cheapest first, and book it; change the weight or box for one order when you need to. <!-- src: packages/couriers/module.php:763 -->
- **Many at once, or by themselves.** Tick several orders and they're booked in the background with the cheapest courier or the one you prefer, or let each order book itself once it's paid. <!-- src: packages/couriers/module.php:908 -->
- **Cash on delivery handled.** Only couriers that collect cash are offered, the amount to collect goes with the booking, and the order is marked paid once the parcel is delivered. <!-- src: packages/couriers/module.php:526 -->
- **Risky orders wait.** Cash-on-delivery orders waiting for the buyer's yes, or from a number that had parcels sent back, are never booked by themselves. <!-- src: packages/couriers/module.php:230 -->
- **Marked sent for you.** A booked order is marked sent with its tracking number, and its timeline says who booked it. <!-- src: packages/couriers/module.php:499 -->
- **Labels ready to print.** Print each label in A6 for label printers or A4, and with Delyva get several labels in one PDF. <!-- src: packages/couriers/module.php:858 -->
- **A tracking page in your look.** Buyers get an email and a page with the steps, the latest scans and the courier's link, in your store's language and colours, with no scripts on it. <!-- src: packages/couriers/module.php:574 -->
- **Tracking on WhatsApp.** Send the buyer a ready message with their tracking link in one click. <!-- src: packages/couriers/module.php:661 -->
- **Updates that can't be faked.** Tracking updates are checked against your courier account's secret, and an old update never moves a parcel back. <!-- src: packages/couriers/module.php:975 -->
- **Returns noticed.** A cash-on-delivery parcel that comes back is marked returned, its stock comes back and the number is remembered. <!-- src: packages/couriers/module.php:99 -->
- **Cancel from Studio.** Ask the courier to cancel a booking, or mark it cancelled after cancelling on their site, and the order can be booked again. <!-- src: packages/couriers/module.php:825 -->

## Invoices and tax

- **Tax on orders.** Charge sales tax, SST, VAT or GST at your store's rate, with prices that include it or the tax added at checkout. <!-- src: views/studio/settings/store.php:88 -->
- **A rate per product.** Give a product its own rate, or none. <!-- src: app/Tax.php:53 -->
- **Tax worked out fairly.** Discount codes lower the tax, delivery can be taxed too, and receipts show the tax in each order. <!-- src: app/Tax.php:69 -->
- **An invoice for every paid order.** Turn on Invoices and each store numbers its own, with no gaps and your own prefix, like INV-2026-00042. Two orders paid at the same moment never share a number. <!-- src: packages/invoices/module.php:95 -->
- **Upsells included.** An order paid online gets its invoice once the buyer is past the upsells, so it lists everything they bought. <!-- src: packages/invoices/module.php:73 -->
- **Invoices that never change.** Each invoice keeps the seller, buyer, lines and money as they were when it was issued, and a refund is marked on it. <!-- src: packages/invoices/module.php:148 -->
- **A link and a PDF for buyers.** The thank-you page and the receipt link to the invoice, in the buyer's language, with an A4 PDF made without any add-on. <!-- src: packages/invoices/Pdf.php:2 -->
- **For your accountant.** Download every invoice of the year as a spreadsheet file. <!-- src: packages/invoices/module.php:803 -->
- **LHDN MyInvois e-invoices.** In Malaysia, send e-invoices to LHDN MyInvois, trying the sandbox first. <!-- src: packages/invoices/MyInvois.php:2 -->
- **Buyers ask for their own.** A buyer gives their TIN or MyKad number on their invoice page and gets an e-invoice, with LHDN's QR code once it's validated. <!-- src: packages/invoices/module.php:487 -->
- **The monthly consolidated e-invoice.** Every other sale goes into one consolidated e-invoice, sent for you from the 1st of the next month. <!-- src: packages/invoices/module.php:600 -->
- **Refunds sent too.** A full refund within 72 hours cancels the e-invoice; later refunds send a refund note. <!-- src: packages/invoices/module.php:571 -->
- **Signed when you have a certificate.** With a digital certificate, e-invoices are signed as LHDN's version 1.1; without one they go as version 1.0. <!-- src: packages/invoices/MyInvois.php:6 -->

## Ad spend and ROAS

- **See which ads pay.** Turn on Ad spend and ROAS and each campaign's spend sits next to the orders its ads brought: sales, ROAS and cost per order. <!-- src: packages/adspend/venturi.json:8 -->
- **Import any export.** Bring in a CSV or Excel export from Meta, TikTok or Google, with its columns in any order, under any title lines, and amounts written like 1,234.56 or 1.234,56. <!-- src: packages/adspend/Sheet.php:204 -->
- **You choose the columns when needed.** When a file uses other column names, pick the day, campaign and spend columns and the header row, then import. <!-- src: packages/adspend/module.php:236 -->
- **Straight from Meta and TikTok.** Add your Meta ad account or connect TikTok, and each day's spend comes in by itself every night. <!-- src: packages/adspend/module.php:518 -->
- **Orders find their campaign.** By the campaign's ID first, so a renamed campaign still matches, then by its name; a tag you match by hand is remembered. <!-- src: packages/adspend/Report.php:149 -->
- **Ad tags ready to copy.** Copy the link tags for Meta, TikTok and Google from the report. <!-- src: packages/adspend/module.php:687 -->
- **Paying or Losing.** Set your break-even ROAS and every campaign shows whether it pays. <!-- src: packages/adspend/module.php:566 -->
- **Blended ROAS too.** See every sale ÷ ad spend, counting buyers who came back without an ad link. <!-- src: packages/adspend/module.php:608 -->
- **Day by day.** See spend, sales from ads and every sale for each day, in your store's time zone. <!-- src: packages/adspend/module.php:655 -->
- **On the Today page.** A card shows the period's spend, ROAS and best campaign. <!-- src: packages/adspend/module.php:784 -->
- **Download as CSV.** Download the campaigns and the tags with no campaign as a spreadsheet file. <!-- src: packages/adspend/module.php:707 -->
- **Undo an import.** Remove one platform's spend for the days you choose. The orders stay. <!-- src: packages/adspend/module.php:316 -->

## Team and access

- **Three roles.** Owners do everything, admins do everything but the team and code uploads, and staff see only orders and contacts. <!-- src: app/Auth.php:2 -->
- **Staff start where they work.** Staff land straight on the orders list. <!-- src: app/Controllers/Home.php:18 -->
- **Refunds by admins only.** Only owners and admins can refund money. <!-- src: app/routes.php:77 -->
- **Add a teammate.** Add a person with a one-time password and copy their sign-in details in one click for a private message. <!-- src: views/studio/settings/team.php:10 -->
- **Switch someone off.** Pause a person's access for a while, or remove them while keeping what they did in the log. <!-- src: views/studio/settings/team.php:40 -->
- **Never locked out.** There must always be at least one active owner. <!-- src: app/Controllers/Settings.php:413 -->
- **Who did what.** An activity log shows the latest changes made in Studio and who made them. <!-- src: views/studio/settings/system.php:69 -->
- **Your account.** Change your name, email and password, and see what you did lately. <!-- src: views/studio/settings/account.php:14 -->
- **Last seen.** The team list shows when each person last signed in. <!-- src: views/studio/settings/team.php:30 -->
- **Two-step sign-in.** After the password, Studio asks for a code from an authenticator app on the phone: scan a QR code to set it up. <!-- src: app/TwoStep.php:32 -->
- **Recovery codes.** Ten one-time codes for a lost phone, shown once and kept only as fingerprints. <!-- src: app/TwoStep.php:70 -->
- **Ask everyone to use it.** The owner can require two-step sign-in, and team members without it set it up before anything else. <!-- src: app/Router.php:87 -->
- **Lost phone help.** The owner can turn two-step sign-in off for a teammate, and the command line can for anyone. <!-- src: views/studio/settings/team.php:42 -->

## Stores and Studio

- **Several stores.** Run several stores from one install, each with its own currency, country, language and time zone. <!-- src: views/studio/settings/store.php:43 -->
- **Switch stores fast.** Change stores from the menu at the top of Studio. <!-- src: views/layout/studio.php:65 -->
- **Safe currency changes.** Studio stops a currency change that would mix up prices on existing products and orders. <!-- src: app/Controllers/Settings.php:79 -->
- **Delete a store safely.** Deleting a store needs its name typed in and keeps its orders. <!-- src: app/Controllers/Settings.php:205 -->
- **Search or jump.** Press Ctrl+K, Cmd+K or / to find pages, flows, products, orders and contacts, or jump to any part of Studio. <!-- src: public/assets/studio.js:279 -->
- **Light and dark Studio.** Studio follows your device's light or dark setting, and you can switch it yourself. <!-- src: views/layout/studio.php:57 -->
- **Works on your phone.** On a phone, Studio has a bottom menu for the main pages. <!-- src: views/layout/studio.php:132 -->
- **First sale checklist.** A short checklist guides you to your first sale, and you can hide it when you are done. <!-- src: app/Controllers/Home.php:107 -->
- **Unsaved change warnings.** Studio forms warn you before you leave with changes you didn't save. <!-- src: public/assets/studio.js:306 -->

## Email

- **Branded receipts.** Buyers get a receipt with your logo, your colour, the items, totals and their address. <!-- src: views/emails/receipt.php:30 -->
- **How to pay in the receipt.** Cash on delivery and bank transfer buyers get the payment instructions in their receipt. <!-- src: views/emails/receipt.php:30 -->
- **Downloads in the receipt.** Digital products arrive as download buttons in the receipt. <!-- src: views/emails/receipt.php:30 -->
- **Confirm button in the receipt.** When you ask cash-on-delivery buyers to confirm, their receipt carries the button. <!-- src: views/emails/receipt.php:45 -->
- **Replies come to you.** Buyers who reply to a receipt reach your store email. <!-- src: app/Orders.php:842 -->
- **New order alerts.** Get an email for each new order, at your own address or another one, or switch them off. <!-- src: app/Orders.php:853 -->
- **Send your way.** Send email through your server, through any SMTP service with STARTTLS or SSL, or write it to a log while testing. <!-- src: app/Mailer.php:53 -->
- **Test email.** Send yourself a test email to check the setup. <!-- src: views/studio/settings/email.php:54 -->
- **Emails never block a sale.** Emails are queued and sent in the background, and tried again if sending fails. <!-- src: app/Mailer.php:35 -->
- **Told when emails don't go out.** If emails fail to send, Today says how many and why, with a link to fix how they're sent, so buyers aren't left without receipts. <!-- src: app/Mailer.php:16 -->

## Developer API and webhooks

- **Developer API.** Let your own app read orders, contacts, products and stores, and mark orders as sent. <!-- src: packages/api/module.php:30 counted: 7 endpoints in ENDPOINTS -->
- **Keys you control.** Make a key per app, shown only once and stored as a fingerprint, and revoke it at any moment. <!-- src: packages/api/module.php:5 -->
- **Read-only by default.** A key can only read unless you turn on "Allow changes". <!-- src: packages/api/module.php:116 -->
- **One store or all.** Limit a key to one store or let it see every store. <!-- src: packages/api/module.php:394 -->
- **Fair use limit.** Each key can make 120 requests a minute, and every answer says how many are left. <!-- src: packages/api/module.php:25 -->
- **Mark sent from your app.** Your app can mark an order as sent with a tracking number, just like Studio does. <!-- src: packages/api/module.php:214 -->
- **Filters and pages.** Filter orders by status, number or date, search contacts, and page through long lists. <!-- src: packages/api/module.php:180 -->
- **Works on picky hosts.** If a host drops the usual key header, the key can be sent in another header instead. <!-- src: packages/api/module.php:125 -->
- **Webhooks.** Tell your other apps the moment there is a new order, a sale, an upsell, a status change, a refund, a new contact, a new lead, or a subscription started, renewed, declined, cancelled or ended. <!-- src: packages/webhooks/module.php:27 counted: 12 events in EVENTS -->
- **Signed deliveries.** Each webhook is signed with its own secret, so your app can prove it came from your store. <!-- src: packages/webhooks/module.php:228 -->
- **Retries.** A failed delivery is tried again, six tries over about 9 hours. <!-- src: packages/webhooks/module.php:496 -->
- **Test and resend.** Send a test to check a webhook, and send any delivery again from the log. <!-- src: packages/webhooks/module.php:355 -->
- **Delivery log.** See the last 25 deliveries and whether each arrived. <!-- src: packages/webhooks/module.php:422 -->
- **Per store or every store.** Send a webhook for one store, or for every store including ones you add later. <!-- src: packages/webhooks/module.php:479 -->
- **Pause a webhook.** Stop sending to an address without deleting it. <!-- src: packages/webhooks/module.php:342 -->

## Security and privacy

- **Secrets locked away.** Payment keys, saved cards, webhook secrets and the email password are encrypted, so a copied database is useless without your config file. <!-- src: app/Crypto.php:2 -->
- **Sign-in protection.** Sign-in tries are limited per address and per email, and the answer takes the same time whether an account exists or not. <!-- src: app/Auth.php:48 -->
- **Password change signs out others.** Changing your password, or turning on two-step sign-in, signs you out on every other device. <!-- src: app/Auth.php:4 -->
- **Each code works once.** A two-step code is refused the second time, even when two sign-ins send it at the same moment. <!-- src: app/TwoStep.php:102 -->
- **Codes in links are signed.** A discount code in a reminder link only works for the order it was sent for. <!-- src: app/Orders.php:536 -->
- **Link previews change nothing.** Opening a confirm link only shows the order: chat apps that preview links can't confirm or cancel it. <!-- src: app/Controllers/Checkout.php:398 -->
- **Forms can't be forged.** Every Studio form carries a secret token, so other sites can't act in your name. <!-- src: app/Router.php:83 -->
- **Safe session cookies.** Studio cookies are hidden from scripts, sent only to your site and only over HTTPS when you use it. <!-- src: app/helpers.php:356 -->
- **Locked-down pages.** Every buyer page has a strict security policy that only runs scripts you added on purpose. A payment service's script is allowed only on the order forms that show its card fields. <!-- src: app/Publisher.php:325 -->
- **Studio can't be framed.** Studio pages can't be shown inside another site. <!-- src: app/helpers.php:300 -->
- **Payments can't be faked.** A return from a payment page only counts for its own payment, and each payment service's answer is checked. <!-- src: app/Controllers/Checkout.php:691 -->
- **Your PHP version stays private.** Venturi removes the header many hosts add to every answer naming the PHP version. <!-- src: public/index.php:12 -->
- **Counted once.** Each sale is announced once, even if a payment service sends its notice several times. <!-- src: app/Orders.php:198 -->
- **Spam stopped.** Order and lead forms carry hidden spam traps, and orders, discount codes, sign-ups and downloads are limited to a sensible number of tries. <!-- src: app/Controllers/Checkout.php:39 -->
- **Safe spreadsheets.** Exported spreadsheets can't run hidden formulas. <!-- src: app/Controllers/Orders.php:82 -->
- **Webhooks stay on the internet.** Webhooks refuse addresses inside a private network, even through DNS tricks. <!-- src: packages/webhooks/module.php:8 -->
- **Secure outside calls.** Calls to payment services and ad platforms only go over HTTPS, with certificate checks and time limits. <!-- src: app/Http.php:25 -->
- **Email links can't be redirected.** Links in emails, such as download links in receipts, use the address you sign in to Studio at: a request with a made-up host name can't change it. <!-- src: app/Core.php:65 -->
- **Private folders blocked.** Code, data and storage folders can't be opened from the web. <!-- src: .htaccess:5 -->
- **Hard-to-guess links.** Order pages and downloads use long random links. <!-- src: app/Orders.php:859 -->
- **Visit counts without IP addresses.** The visit log keeps a random visitor id, not the visitor's IP address. <!-- src: public/index.php:111 -->
- **No calling home.** Venturi doesn't send your data anywhere you didn't set up. <!-- src: README.md:49 -->
- **Wrong API keys slowed down.** Too many tries with a wrong API key from one address are blocked for 10 minutes. <!-- src: packages/api/module.php:96 -->

## Install, update and command line

- **Browser installer.** Open your site and a one-page installer checks the server, creates the database tables, your account and your first store, and writes the config file. <!-- src: app/Controllers/Install.php:2 -->
- **Server check first.** The installer tells you what your server is missing before you start. <!-- src: app/Controllers/Install.php:139 -->
- **Smart defaults.** The installer guesses your currency from your browser's language. <!-- src: app/Controllers/Install.php:173 -->
- **Works on locked-down hosting.** If the folder isn't writable, the installer shows the config file for you to save yourself. <!-- src: app/Controllers/Install.php:47 -->
- **Install from the command line.** `php venturi install` sets everything up without a browser, for scripts and hosting panels, with passwords read from standard input so they stay off the command line. <!-- src: venturi:44 -->
- **A zip with every release.** Download venturi.zip from the latest release and upload it through any hosting panel's file manager, with step-by-step instructions for cPanel and a checksum to check it. <!-- src: .github/workflows/release-zip.yml:1 -->
- **cPanel's cron works as pasted.** Where `php` in a cron job is PHP's web build, the worker hands itself to the command-line PHP beside it, and Studio's cron line names the command-line PHP of your site's version. Tried on a real shared cPanel account. <!-- src: venturi:12 -->
- **Plain words when PHP lacks something.** Studio and the command line say which PHP version or extension is missing and where to turn it on in cPanel, instead of a blank error page. <!-- src: app/boot.php:32 -->
- **Pictures upload without fileinfo.** On hosts that leave PHP's fileinfo off, Venturi reads a picture's type from the picture itself. <!-- src: app/Media.php:32 -->
- **Apache, nginx or OpenLiteSpeed.** Run on Apache with the included files, on nginx with the example settings, or on OpenLiteSpeed with its .htaccess support on and the settings in the README. <!-- src: README.md:91 -->
- **HTTPS, HTTP/2 and HTTP/3.** Works over all three as it is. Move to https later and your pages are published again with https links. <!-- src: app/Core.php:65 -->
- **Send http:// visitors to https://.** One switch moves pages and Studio to https, campaign tags kept, while forms and payment notices sent to http still arrive. <!-- src: public/index.php:24 -->
- **Keep your address.** The site address is set at install and can be kept, so signing in from an IP address or another name never changes your links. <!-- src: app/Core.php:68 -->
- **Database updates on their own.** After an update, database changes run once, on the first visit that needs them, so no order meets a half-updated database. When you copy a new version in by hand, they wait until all their files have arrived. <!-- src: app/Core.php:24 -->
- **Command line tools.** Install without a browser, run the background worker, update the database, publish every page again, reset a password, turn off two-step sign-in, check the status, make a new app key, check a package zip, make and restore backups, move the site to a new address, or run the public demo. <!-- src: venturi:310 counted: 14 commands in the help text -->
- **Clear upload limits.** A file bigger than the server takes is told plainly, with the PHP settings to raise, not shown as an expired page. <!-- src: app/Router.php:110 -->
- **Worker as a service.** Keep the worker running as a service, and it picks up updates and new packages within a minute without a restart. <!-- src: venturi:97 -->
- **Health page.** See if anything needs a look (a plain http address, no https redirect, reminders on without cron, Cloudflare in front without TRUST_PROXY), waiting and failed jobs, when the cron worker last ran, the cron line to copy, server checks and packages that didn't load. <!-- src: views/studio/settings/system.php:15 -->
- **Retry failed jobs.** Try failed background jobs again, or clear them, with one button. <!-- src: views/studio/settings/system.php:64 -->
- **Public demo mode.** Run a demo where each visitor gets a store of their own, full of a month of sales, for an hour. It refuses shared settings, runs nobody's code, sends no email, calls no outside service, and removes each store with every row and picture when its time is up. See [docs/DEMO.md](DEMO.md). <!-- src: app/Demo.php:1 -->
- **Daily tidy-up.** Old visit marks, finished jobs, temporary files and old logs are cleared once a day. <!-- src: app/Core.php:113 -->
- **Nothing extra to install.** Plain PHP and MySQL, with no add-on packages to download. <!-- src: tests/run.php:251 -->

## Quality (tests)

- **Built-in checks.** One command runs Venturi's own checks and says which pass. <!-- src: tests/run.php:4 counted: 56 T::section() calls -->
- **Whole sales tested.** With a test database, the checks run real cash-on-delivery and online sales, discount codes, publishing and modules from start to finish, plus finishing a left order, confirming and returns, reminders, two-step sign-in, affiliates, backups with restores and off-site copies, tax, invoices and e-invoices, courier bookings, ad spend, the chat sales page and its AI answers, card payments on the order form, and subscriptions with renewals, declined cards, reminders, payment plans and members' sign-in, with stand-ins for the courier, MyInvois, ad platform, AI and Stripe services. <!-- src: tests/run.php:977 -->
- **Tested on every push.** GitHub runs the checks on PHP 8.3, 8.4 and 8.5, against MySQL 8.4 and MariaDB 10.6, 11.4 and 11.8. <!-- src: .github/workflows/tests.yml:1 -->
- **Codes checked against the standard.** Two-step codes are tested against the RFC 6238 examples, and split-test numbers against known values. <!-- src: tests/run.php:619 -->
- **Your shop is safe from tests.** The checks refuse to run on your shop's own database and write only to a temporary folder. <!-- src: tests/run.php:804 -->
- **Colours checked.** Every colour choice is tested so words, marks and buttons stay readable on every background. <!-- src: tests/run.php:541 -->
- **Translations complete.** Each language is checked for missing, empty or broken phrases. <!-- src: tests/run.php:432 -->
- **Bad packages refused.** The checks prove that unsafe or broken package zips are turned away. <!-- src: tests/run.php:348 -->
- **Guides match the code.** The checks make sure the module and payment blueprints only describe things that exist. <!-- src: tests/run.php:385 -->
- **Security rules tested.** Page security policies, encryption and address handling are checked on every run. <!-- src: tests/run.php:528 -->
