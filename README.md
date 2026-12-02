# Blokbay Crypto Tickets – Decentralized USDT & USDC Payments for Shopware 6

> **Decentralized crypto payment gateway** by [Blokbay](https://blokbay.com/crypto-payment-gateway): non-custodial, each payment is settled on the blockchain and goes straight to your own wallet, never to a Blokbay wallet. The 1% fee is withheld in the same transaction.

**All Blokbay crypto payment plugins and guides: https://blokbay.com/crypto-payment-gateway#plugins**

Sell event tickets in crypto and split each sale between the organizer, the venue and up to 6 partners (venue, co-organizer, artist,
promoter, charity): up to 7 wallets per payment, the organizer included. Every wallet is paid in the same blockchain transaction in which
the buyer pays: nobody waits for a payout and Blokbay never holds the funds. 1% of each payment, shared in proportion by all wallets.

## How it works
- Product tab "Crypto ticket split": event name, organizer wallet (empty = main wallet of the settings), partners with wallet and share.
  Every wallet is checked when saved (EIP-55 checksum), shares have at most 2 decimals and add up to at most 100%: the organizer receives
  the rest. Shares set on a product with variants apply to every variant (ticket category) unless a variant has its own.
- At checkout the Blokbay crypto payment method sends the payment with the `split` field: the principal wallet receives the rest, the
  others a fixed amount, calculated in cents with the same rounding as the Blokbay plugins for WordPress. Shipping, fees and products
  without shares go to the main wallet. Before an order is marked as paid the wallets and amounts of the payment are checked.
- When an order cannot be split (split not active on the account, below 10 USD, a share below 1 USD, more than 7 wallets) it is paid in
  full to the wallet of your Blokbay account and the parts you have to pay yourself are recorded. In the settings you can instead refuse
  the crypto payment for those orders.
- Orders > Crypto tickets: summary per event (tickets, orders, revenue, share of each wallet "paid on payment" or "to pay yourself").

Requires the extension **Blokbay crypto payments** (BlokbayPayment 1.2 or later): same keys, same webhook URL. Shopware 6.7.
Split payments are made in USDC/USDT on EVM networks; partners only need an EVM wallet address. The organizer and the partners are
responsible for their events, their tickets and their obligations towards the buyers.

---

# Blokbay Krypto-Tickets & Einnahmenaufteilung (Deutsch)

Tickets mit Krypto verkaufen und jede Zahlung zwischen Veranstalter, Location und bis zu 6 Partnern aufteilen (bis zu 7 Wallets), in
derselben Transaktion. Blokbay verwahrt nie Gelder, 1 % pro Zahlung. Anteile im Produkt-Tab „Crypto ticket split“ (EIP-55-Prüfung,
Summe höchstens 100 %), Übersicht pro Veranstaltung unter Bestellungen > Crypto tickets. Nicht aufteilbare Bestellungen werden vollständig
an das Wallet des Blokbay-Kontos gezahlt, die selbst zu zahlenden Anteile werden festgehalten. Benötigt „Blokbay Krypto-Zahlungen“.

## Test mode

In the Blokbay dashboard ([Payments on your site](https://blokbay.com/dashboard/gateway)) turn on Test mode. It is off by default and turns off on its own after 24 hours. While it is on, the payments your site creates are test payments: the payment page says TEST, shows no address or QR code and has a "Simulate payment" button, which sends your site the usual payment.paid webhook with "test": true. No money moves and no fee is charged.

Warning: while test mode is on, real orders on your site can also be marked as paid without any payment. Turn it off before you go back to real sales.

Test mode does not cover orders split between several wallets: those are always real payments. To try the split itself, make a small real order.

A real payment of 1 USD with USDC on Polygon or Base also stays available, for a few cents of network fee.
