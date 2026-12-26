# New vendors

A shop is typed once on **Vendors, New vendor**. It waits for an admin. After
the admin's yes accounting makes it in its own books and in the DMS, and this
system asks every minute how far it is (`crm:follow-new-vendors`).

- `App\Services\NewVendors` is the only class that talks to accounting about
  this. The rules (same number, same vendor; nothing made twice) are there, in
  accounting's `docs/new-vendors.md`.
- `clients.vendor_state` says where a client is. It is null on every client from
  before: those keep syncing through `AccountingVendorSync`, as does a client
  that is `done`. One that is on its way does not, so nothing leaves unapproved.
- The older New client form and "convert to client" (the Android app uses them)
  make a client that needs details. A CSV import works as it always did.

## Setting it up

Nothing to set: the secret both sites share (`PACKRS_WEBHOOK_SECRET` here) opens
it. Off, Practice and Live are switched in accounting, on New Vendors, and this
site follows within five minutes. While it is off everything works as before.
`ACCOUNTING_NEW_VENDORS_URL` with `ACCOUNTING_API_TOKEN` comes first if set, and
then new clients wait for approval even while accounting has it off.

## The menu

`src/lib/menu.js` holds it. Each page keeps its old address and is a tab in one
of eight sections; `npm test` checks that no page is left without a tab.
