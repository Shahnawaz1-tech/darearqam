# Phase 6 proposal: WhatsApp, fee payments, Wifaq and a phone app

Written 24 December 2026. **Steps 6a (Wifaq) and 6c (bank details and Raast QR on challans) were approved and built the same day**; see [PROGRESS.md](PROGRESS.md). Nothing else here is built. It waits for your answers in section 8. Sections 2 and 5 describe the app before 6a.

Prices and rules change often. Each one says where it came from. "Third party" means a company's own page, not the official source, so confirm it before relying on it.

## 1. Short answer

Build first what needs no outside account, contract or payment. Everything automatic needs a public server first.

| Step | What you get | What it needs from you | Running cost | Size |
|---|---|---|---|---|
| **6a. Wifaq** | Admission list per darja, missing-data check, Wifaq numbers, result entry | A sample of what Wifaq shows your madrasa | None | Medium |
| **6b. Phone and messages** | Install on the phone, push notifications, "send on WhatsApp" buttons | A public server with HTTPS | None | Medium |
| **6c. How to pay** | Raast QR and bank details on every challan | The QR image from your bank | None to us | Small |
| **6d. Automatic WhatsApp** | Alerts and fee reminders sent by the system | A Meta business account and payment card | Per message | Large |
| **6e. Payments recorded by themselves** | A paid challan is marked paid without typing | A 1BILL agreement with your bank, or a gateway merchant account | Bank or gateway fees | Medium to large |
| **6f. Play Store** (optional) | The same app listed on Google Play | A Google developer account | One-time fee | Small |

"Size" compares the parts with each other. It is not a time promise.

## 2. What the app already has

- **WhatsApp alerts, partly.** After repeated late or absent marks the app queues a message to the guardian through Meta's Cloud API, and can send SMS through Twilio. A guardian has a "may receive alerts" tick box, off by default. A log keeps each attempt.
- **Phone install.** The site can be added to a phone's home screen and marks attendance without internet.
- **Payments.** Office entry only. No online payment code. Sending the same payment form twice already records one payment, which is the base a payment gateway needs.
- **Wifaq.** An exam can be marked as a Wifaq exam, and the public website looks up results by roll and registration number. There is no separate Wifaq registration number or Wifaq roll number.
- **Challan note.** Fee setup has a free-text note printed on challans, so bank details can be printed today.

## 3. WhatsApp

### Faults in the current alerts, to fix before turning them on

1. **One WhatsApp number and key for all madrasas**, set in the server's settings file. The message does not name the madrasa. The platform would pay for everyone, with no limit per madrasa.
2. **"Sent" only means Meta accepted the request.** The app never learns whether it was delivered or failed.
3. **Consent is a tick box with no date or name**, and a parent cannot opt out from the message.
4. Alerts wait in a queue, so a queue worker must run on the server.

### Meta's rules today

- Charged per delivered message, by type. Fee reminders and absence alerts are "utility" messages ([pricing](https://developers.facebook.com/documentation/business-messaging/whatsapp/pricing)).
- Since 1 October 2026 replies to parents are charged too, after 1,000 free replies per number each month (same page).
- You may message a person only if they gave their number **and** agreed to be messaged, and you must honour a request to stop ([policy](https://whatsappbusiness.com/policy/)).
- A new business account may message 250 different people in 24 hours, outside an open chat. Business verification is one way to raise that to 2,000 ([limits](https://developers.facebook.com/documentation/business-messaging/whatsapp/messaging-limits)). All numbers in one account share the limit.

**Price.** Meta says Pakistan's utility rate went up on 1 October 2026, but I could not read the figure on its pages. A third-party price page ([ManyContacts](https://www.manycontacts.com/en/whatsapp-api-pricing-pakistan/)) gives **US$0.015** per utility message. At that rate, 400 messages a month for one madrasa is about **US$6**. Check Meta's rate card before deciding.

### Three ways to do it

| Way | For | Against |
|---|---|---|
| **A. "Send on WhatsApp" button.** Opens WhatsApp with the message written; a staff member presses send | Free, no setup, works now | By hand, one at a time. Not for bulk sending |
| **B. Each madrasa's own number** (recommended for automatic sending) | Parents see their madrasa. It pays its own bill. One madrasa's complaints do not hurt another | Each madrasa needs a Meta account and approved message texts |
| **C. One platform number for all** | One setup | Shared limit and shared reputation. You pay and must bill madrasas |

**Suggested:** A now, then B. For B, each madrasa's key is stored encrypted and never shown again; later, if many madrasas join, you can apply to Meta as a "Tech Provider" so they connect with a few clicks.

What B includes: per-madrasa settings, message texts in Urdu and English naming the madrasa, consent with date, stop requests, delivery status from Meta, a monthly message limit, and the same tests against another madrasa as other modules.

## 4. Fee payments

**One rule for every option:** money goes straight from the parent to the madrasa's own account. The platform never holds it, and never sees a wallet PIN or card number.

| Option | How it works | What we build | Check first |
|---|---|---|---|
| **Raast QR and bank details** | The parent pays from any bank app; the office records it as today | Upload the madrasa's QR; print it on challans | Ask your bank for a merchant QR |
| **1BILL voucher number** | The challan carries a number payable from bank and wallet apps | Numbers on challans, then import the bank's paid list | Whether your bank offers 1BILL to schools, and in what form it reports payments |
| **JazzCash or Easypaisa gateway** | "Pay now" button in the parent's account | Checkout, signed confirmations, daily matching | Whether the madrasa can get a merchant account |

What I found:

- 1LINK says education institutions can be collected for through [1BILL](https://1link.net.pk/products-services/bill-payment-service), by its member banks and others. It does not publish how a school applies or what it costs.
- 1LINK describes [Raast merchant payments](https://1link.net.pk/products-services/1go) with static and dynamic QR codes and payment notices to the merchant.
- Third party: a parent is not charged for a Raast merchant payment, the merchant's bank may charge the merchant, and the merchant may not add a fee ([summary](https://which.pk/money/guides/raast/)).
- JazzCash, Easypaisa and State Bank pages **refused to be read**. Third-party pages say a merchant needs an NTN, CNIC and business bank account, and quote fees of about 1.5% to 2.5% that do not agree with each other. Treat all of that as unconfirmed.
- I did not find the licence rule for a company that collects money for others. The rule above (we never hold money) avoids the question; ask a lawyer before ever changing it.

Online zakat and donations are **not** part of this proposal. They depend on the mufti's answers.

## 5. Wifaq ul Madaris

From Wifaq's [online admission guide](https://www.wifaqulmadaris.org/downloads/OnlineAdmissionProcess_1447.pdf):

- From 1447, every darja, including Hifz, is admitted online only, by the madrasa, not the student.
- The madrasa types **one student at a time** into Wifaq's website. I found no file upload and no public API.
- A student already registered is entered by registration number (رقم التسجیل). A new one needs CNIC or B-form details; boys in several darjas need a photo with a blue background; girls' photos are not allowed.
- After that: print the fee challan form, get it signed and stamped, pay at the bank, and send the class lists to the Wifaq office.

So an "export file" would have nowhere to go. What helps:

1. Per student: Wifaq registration number. Per exam year: darja and Wifaq roll number.
2. An admission list per darja showing who lacks a B-form, date of birth or photo, printable and as a spreadsheet, in the order the office types it.
3. Results typed in or imported from a spreadsheet by roll number, then shown in result cards and on your website.

I would **not** log in to Wifaq's website for you or store its password. The guide gives every madrasa its affiliation number as the first password: **if yours is still that, change it.**

Timing: Wifaq's [site](https://www.wifaqulmadaris.org/) gives 2 to 7 January 2027 for the Hifz exam and 9 to 14 January 2027 for the books exam, so result entry would be useful soon after. Darja Oola's single-fee admission window is Muharram to Safar (about June to August 2027).

I need from you: what your madrasa sees after logging in (result page and admission screen), with students' names covered.

## 6. A phone app

The site can already be installed. The install name is fixed as "Madrasa Dar-e-Arqam" for everyone, which must change before other madrasas join (the same open question as decision K).

| Option | What it is | Verdict |
|---|---|---|
| **Installed web app with push notifications** | Notices, absence, fees and results arrive on the phone | **Do this.** Free. On iPhone it works only after "Add to Home Screen" ([Apple's WebKit](https://webkit.org/?p=13878)) |
| **Play Store listing** of the same app | Easier to find on Android | Later. Third party: a one-time fee, and a new personal account needs 12 testers for 14 days first ([summary](https://trystorewatch.com/blog/google-play-developer-account)) |
| Separate native app | A second program to build and maintain | Not recommended |

Push needs two server keys (you would add them to the settings file), a place to keep each phone's permission, and a running queue worker.

## 7. Before anything automatic

Push notifications, automatic WhatsApp and automatic payment records all need a **public server** with a domain, HTTPS, a queue worker, the scheduler, and backups with a tested restore. Meta and the banks cannot reach a computer at home. Two-factor sign-in for owners and admins should come with it.

6a and 6c can be built and used without that.

## 8. Decisions

| | Question | Suggested |
|---|---|---|
| AA | Which order? | 6a, 6b, 6c, then 6d and 6e when the server and accounts exist |
| BB | Is there a public server and domain, or should one be planned? (also open as decision H) | Plan it before 6b |
| CC | WhatsApp: whose number, and who pays? | Each madrasa's own; button-to-send meanwhile |
| DD | Which bank does the madrasa use, and does it have a JazzCash or Easypaisa merchant account? | Ask the bank about a Raast QR and 1BILL |
| EE | Which board? | Wifaq ul Madaris al-Arabia first; others later if a madrasa needs them |
| FF | Play Store now or later? | Later |
