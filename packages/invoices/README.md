# Invoices

A numbered invoice for every paid order. Each store numbers its own invoices with no gaps. Each
invoice keeps a copy of the seller, the buyer, the lines and the money as they were when it was
issued, so it never changes afterwards.

## When an invoice is issued

- **Paid online:** once the order is complete. When upsells follow the order form, that's about
  4 minutes after payment, so the invoice lists the upsells the buyer took.
- **Cash on delivery and bank transfer:** when you mark the order paid.
- **Orders paid before the module was on:** they get no invoice. If an invoice job ever fails, the
  panel shows **Issue N missing** for paid orders that have none.
- **Free orders:** an order of 0 with no discount code gets no invoice.

## Numbers

**Numbers start with** is the prefix, `INV-{YYYY}-` by default:

- `{YYYY}` is the year, `{YY}` its last two digits and `{MM}` the month, in the store's time zone.
- **Digits in the number** pads the number: `INV-2026-00042`.
- **Next number** carries on from invoices you made elsewhere.

Numbers never repeat or go back. Two orders paid at the same moment wait for each other, so they
never share a number.

## What buyers see

- **A link:** an **Invoice** link on the thank-you page and in the receipt email, once the order
  is paid. Turn it off with **Show buyers their invoice**.
- **The page:** it opens with the order's private link, in the store's language (7 languages).
  Every word can be changed in Settings › Wording › Invoices.
- **Download PDF:** gives an A4 PDF with the same content.
- **The invoice itself:** your business name, registration and tax numbers, address and contact;
  the buyer; each line; delivery, discount and tax (taken from prices that include it, or added on
  top); the total and how it was paid; and your note.

A refund marks the invoice. A part refund shows the amount refunded, and a full refund or a
cancelled order marks it **Refunded** or **Cancelled**. The invoice keeps its number either way.

## For your accountant

**This year (CSV)** downloads every invoice of the year. Each row has the number, date, order,
buyer, subtotal, delivery, discount, tax, whether prices included the tax, total, refunded amount,
status and the MyInvois code. Add `?year=2025` to the address for another year.

## LHDN MyInvois (Malaysia)

Turn on **Send e-invoices to LHDN MyInvois**. Start with the sandbox, then switch to production.
Then fill in:

- **Your keys:** the client ID and secret from the MyInvois portal (Representatives › View and
  register ERP).
- **Your business:** your TIN, your registration number, your SST number if you have one, your
  MSIC code and activity, and your address and phone.
- **What you sell:** an LHDN classification. **022 Others** is the default.

Then press **Test the connection**. It signs in and checks your TIN with your registration number.

Buyers get e-invoices in two ways:

- **On their own:** a buyer can ask on their invoice page until the month ends. They give their
  TIN, or their MyKad or passport number, and their address. Their invoice goes to MyInvois on its
  own. Once LHDN validates it, its QR code and e-invoice code show on the invoice page and the PDF.
- **Together, once a month:** every other sale of the month goes into the consolidated e-invoice
  ("General Public", one line per receipt). It is sent from the 1st, because LHDN wants it within
  7 days. Turn off **Send each month's consolidated e-invoice by itself** to send it with the
  button in the panel instead.

Refunds and corrections:

- **Refunds:** an e-invoice refunded in full within 72 hours of being sent is cancelled at
  MyInvois. Later refunds, and part refunds, send a refund note that points at it.
- **Errors:** the panel shows each e-invoice's status. Point at **Not accepted** to see LHDN's
  reason, and press **Send again** after fixing it.

How documents are sent:

- **Signed or unsigned:** with a digital certificate (PEM, or a .p12 file in base64) e-invoices
  are signed as version 1.1. Without one they go unsigned as version 1.0, which LHDN still accepts.
- **Currency:** MyInvois e-invoices here are in ringgit, so the store must sell in MYR.

What has and hasn't been tested:

- **Built to LHDN's published method:** the documents follow LHDN's SDK (UBL 2.1 JSON, its code
  lists and its sums). The signature was checked against LHDN's own signed samples.
- **Not yet tried on the live sandbox:** that needs a business's own sandbox keys. Try the sandbox
  before production.
- **Not covered:** refunds made after the month's consolidated e-invoice was sent get no refund
  note of their own. The CSV lists them for your accountant.
