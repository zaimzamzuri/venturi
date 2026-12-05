# Unfinished order reminders

Some buyers fill in the order form, go to pay, and stop: the bank page took too long, the phone
rang, they wanted to think. Their order is saved in **Orders › Unfinished**. This module brings
them back.

## What buyers get

- **An email** an hour after they left (or when you choose), with their order and one button:
  **Finish my order**. It opens their order, ready to pay, with the ways to pay of their order form.
  Nothing to type again.
- **A second email** a day later (or never), with a discount code if you want to offer one. The
  link applies the code by itself, even on order forms that don't ask for codes.
- **Nothing** once the order is paid, or when they placed another order since.

Buyers who left a phone number (the only way to reach those who gave no email) are listed in the module's panel, in **Message them on WhatsApp**.
Each has a button that opens WhatsApp with the message typed in, and the same link to their order.

## Set it up

1. Turn the module on. The emails start with the next unfinished order.
2. Choose when the first and second emails go out, for each store.
3. To offer a discount, make a code in **Discount codes** (say `COMEBACK10`) and type it in
   **Discount code to offer**.
4. Change the emails' words in **Settings › Wording › Emails**, and the WhatsApp message in
   **Settings › Wording › WhatsApp messages**. They're in the store's language to start with.

Emails go out from the background jobs, so a cron line for `php venturi worker` keeps them on time
(Settings › System says when it isn't running).

## What it counts

The panel shows, for the last 30 days: orders still unfinished, orders that got a reminder, and
orders **won back**: paid, or placed to pay on delivery, after a reminder, with what they came to.
