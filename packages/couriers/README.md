# Couriers

Book couriers from Venturi, through EasyParcel or Delyva, in Malaysia. Prices come from your own
courier account. You can book with one click from an order, tick several orders at once, or let
every order book itself. Then:

- Each order is marked sent with its tracking number.
- The buyer gets a tracking email and a tracking page with your store's look.
- Cash-on-delivery orders are marked paid when the parcel is delivered.

## Connect a courier service

Choose one in **Courier service**:

- **EasyParcel:** create an application in EasyParcel's Developer Hub (developer.easyparcel.com ›
  Applications). Give it the **Redirect URI** shown on the module page. Paste its client ID and
  secret here, save, then press **Connect EasyParcel** and sign in.
  - For tracking updates, add the webhook address shown on the module page to your application,
    with the three topics listed there. Without it, each parcel is checked every few hours.
  - To try it first, sign in with an EasyParcel demo account. Its bookings aren't real.
- **EasyParcel with an API key:** for older accounts with a key from EasyParcel › Integrations ›
  API. Tick **It's a demo account's key** to try it with EasyParcel's demo. With a key,
  EasyParcel sends no tracking updates, so each parcel is checked every few hours.
- **Delyva:** paste your API key and customer ID from Delyva's customer portal (Settings › API
  Integrations). The company ID is optional: with it, the tracking page lists every scan. Press
  **Test connection**. It reads your API secret and asks Delyva to send tracking updates. To try it
  first, sign up at demo.delyva.app; its key works the same way.

Then fill in where parcels are sent from. **Test connection** shows your balance (EasyParcel).

## The parcel

- **Weight:** a parcel weighs what its products weigh (Products › each product's weight). Then:
  - **Weight of a product without one** counts for products without a weight.
  - **Packing weight** is added to every parcel.
- **Box size:** used for every parcel. You can change the weight and the box for one order when you
  book it.
- **Downloads only:** orders with nothing to deliver aren't offered for booking.

## Booking

- **From an order's page:** the **Courier** card shows the weight, the box and any cash to collect.
  Press **Get prices**, choose a courier, and press **Book**. It's booked and paid from your courier
  account.
- **Several at once:** the module page lists **Ready to send**. These are paid orders, and
  cash-on-delivery orders, not booked yet. Tick them and press **Book the ones ticked**. They're
  booked in the background with the cheapest courier, or your **Preferred courier** when you name
  one.
- **Automatically:** turn on **Book each order automatically**. Each order is booked once it's paid,
  or placed with cash on delivery, the same way as booking several.
- **Who decides what's offered:**
  - **Hand parcels over by** picks pick-up, drop-off or both. EasyParcel's drop-off services need a
    **Drop-off point code**.
  - **Collection day** picks today (when booked before 12:00 on a weekday) or the next working day.
- **Cash on delivery:**
  - Only couriers that collect cash, within their limits, are offered.
  - The amount owed goes with the booking.
  - When Payments › Cash on delivery asks buyers to confirm, an order waits for their yes. So does
    one from a number that had parcels sent back. These show **To confirm** and are never booked by
    themselves.
- **One booking at a time:** an order with a live booking can't be booked again, even from two tabs
  at once. Cancelling the booking frees it.

After booking, the card on the order shows:

- the tracking number and the label (A6 for label printers, or A4)
- a link to the buyer's tracking page
- **Send on WhatsApp**, a message with the tracking that's ready to send
- **Check now**
- **Cancel booking**: it asks the courier to cancel. If the courier won't, cancel it on their site
  and mark it cancelled here.

With Delyva, tick bookings on the module page to get their labels in one PDF.

## What happens next

Tracking updates move each booking along: booked, picked up, on the way, out for delivery,
delivered. They also cover delays and parcels sent back.

- **Sent:** once the booking has a tracking number, the order is marked sent with it. The
  timeline says who booked it.
- **The email:** the buyer gets it as soon as it's booked, or when the courier picks it up, or
  never (**Email buyers their tracking**). It's sent once.
- **Delivered:** a cash-on-delivery order is marked paid.
- **Returned:** a cash-on-delivery order that comes back is marked returned. Its items go back in
  stock, and new orders from that number show a warning.
- **Cancelled:** the order is no longer marked sent, so it's back in **Ready to send**.

Each update is checked: EasyParcel's are signed with your client secret and Delyva's with your API
secret. Others are refused. An old update never moves a parcel back.

## What buyers see

- **The tracking page:** it opens with the order's private link. It shows the steps, where the
  parcel is, the courier, the tracking number, a link to the courier's own page and the latest
  scans. It's in your store's language (7 languages) and look. It's kept out of search engines and
  runs no scripts.
- **A link to it:** **Track your parcel** shows on the thank-you page and in the receipt email once
  there's a tracking number. Turn it off with **Tracking link on the thank-you page**.
- **The wording:** every word on the page, the email and the WhatsApp message can be changed in
  Settings › Wording.

## What has and hasn't been tested

- **Built to the published APIs:** EasyParcel's Open API (version 2026-09, sign-in with OAuth),
  EasyParcel's older API-key API, and Delyva's API. The tests run against a stand-in that checks
  every field sent against those documents.
- **Not yet tried on the live services:** that needs your own accounts. Try a demo account first
  (both services have one).
- **Delyva's tracking updates:** the payload and the signature follow Delyva's documents, which
  don't show a full example. If an update is refused, **Check now** and the checks every few hours
  still move parcels along.
- **Not covered yet:**
  - live courier rates at checkout (delivery there is still the store's flat rate)
  - couriers outside Malaysia
  - labels in one PDF with EasyParcel (each label opens on its own)
