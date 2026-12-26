# Online payments for plan invoices

Madrasas can pay an invoice of the software office with Safepay (cards), JazzCash or Easypaisa. Nothing is on until the platform's owner enters keys, makes a test payment and switches it on. Paying into a bank or wallet account by hand works as before and needs none of this.

This is only about madrasas paying for the software. Student fees are not part of it.

## What you need

| Gateway   | Open an account at                                                                                                        | It gives you                                                                                  | Papers                                                                 |
| --------- | ------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------- |
| Safepay   | [Test account](https://sandbox.api.getsafepay.com/dashboard/signup), no papers needed. For real payments: their dashboard | Public key, secret key, webhook secret. Test and real keys are different                      | For real payments: CNIC, NTN and a bank certificate; about 5 to 7 days |
| JazzCash  | JazzCash business (merchant) sign-up                                                                                      | Merchant ID, password, integrity salt (also called hash key), and their integration guide     | Ask JazzCash                                                           |
| Easypaisa | Easypaisa business (merchant) sign-up, "Easypay"                                                                          | Store ID, account number of the store, user name and password for the connection, their guide | Ask Easypaisa                                                          |

Open the accounts yourself and never send a key by message or email. The keys are typed on one page only: **Platform → Plan payments → Your accounts → Online payments**.

## Switching one on

1. **Enter keys**, "Test payments", with the test keys of the gateway.
2. **Test payment.** Use the test card or test wallet of the gateway's guide. The page says whether it came through.
3. **Change keys**, "Real payments", with the real keys. All of them are asked for again.
4. **Test payment** with a small real amount. It goes to your own merchant account, the gateway keeps its fee, and it is not counted as income here.
5. **Switch on.** Only now do madrasas see "Pay online" on their open invoices.

New keys always switch the gateway off again until a test payment came through with them. For Safepay, also copy the webhook address from the card into the settings of the Safepay account, and choose the event `payment.succeeded`.

## What happens when a madrasa pays

1. The owner or an admin presses "Pay online" on an invoice. The amount is always what is left on it; a number sent by the browser is not read.
2. Safepay and JazzCash: the payer goes to the gateway's own page. Easypaisa: the payer writes the number of the wallet and agrees in the Easypaisa app.
3. This server asks the gateway how the payment stands. That happens when the payer comes back, when Safepay calls, every ten seconds while the page waits (for three minutes), and every five minutes by the regular check.
4. When the gateway says it is paid, and what it tells about number, amount and currency is what was asked for, the payment counts at once. An invoice that is then fully paid moves the plan's last day to the end of its period. An invoice without a period, or with one that is already over, moves nothing.
5. The platform's owner and billing people, and the owners of the madrasa, get an email.

| What can happen                                           | What the software does                                                                                                 |
| --------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------- |
| The payer closes the window after paying                  | The regular check finds it                                                                                             |
| The gateway tells about the same payment many times       | It is written down once                                                                                                |
| The invoice was cancelled or paid by hand in the meantime | The money is in the list of payments as "waits to be checked". You choose what it is for, or refuse it and pay it back |
| Another amount or currency, or another payment            | It counts for nothing, is marked "Look at it", and you get an email                                                    |
| Someone returns with a made-up "success"                  | Nothing: what comes with the browser is never read                                                                     |
| The gateway does not answer                               | The payment stays open and is asked about again. After three days it is given up; "Check again" still works            |
| Nobody pays                                               | The attempt ends as "Given up" after three days                                                                        |

**Paying money back** is done in the gateway's own account. Then write the refund down on the payment, as for any other. The software does not send money.

## Safety

- Keys are encrypted with the application key (`APP_KEY`), never sent to a page and never in a log or the activity list. If `APP_KEY` changes, enter them again.
- Only the platform's owner opens this page. Changing keys and switching on or off ask for the password again and are in the activity list.
- No card number ever comes to this server: it is typed on the gateway's page. A wallet number is passed on and not stored.
- Safepay's calls are only accepted with their signature (HMAC-SHA512 over the exact text). Even then this server asks Safepay itself before anything counts.
- JazzCash's form holds the merchant's password as a hidden field, because JazzCash wants it so. It is of no use without the integrity salt, which never leaves the server.
- JazzCash may leave the amount out of its answer. Then only the signature protects it: the amount is part of the signed form, so the payer cannot change it, but this server cannot compare it afterwards. Look at the first real payments in the JazzCash account as well.
- Easypaisa's answer names no currency. The amount is compared.
- Easypaisa gets the wallet number and the email address of the person who pays. The payer is told so.

## What was read, and what was not

- **Safepay** was written from its own guide: [taking a payment](https://safepay-docs.netlify.app/build-your-integration/express-checkout), [asking about one](https://safepay-docs.netlify.app/concepts/fetch-tracker), [its states](https://safepay-docs.netlify.app/concepts/tracker-states) and its [PHP library](https://github.com/getsafepay/sfpy-php).
- **JazzCash and Easypaisa** show their guides to merchants only. Their part was written from public programs that use them: [omnipay-jazzcash](https://github.com/moeen-basra/omnipay-jazzcash), [jazzcash](https://github.com/zfhassaan/jazzcash), [omnipay-easypaisa](https://github.com/moeen-basra/omnipay-easypaisa) and [easypaisa](https://github.com/zfhassaan/easypaisa). They agree on the main points, but nobody has confirmed them to us. If the test payment does not come through, the official guide is needed; then one file changes: `app/Services/Gateways/JazzCashGateway.php` or `EasypaisaGateway.php`.
- **No real gateway has been called yet**, not even a test system. That needs your accounts.

## On the server

- Run the migration `2028_01_11_000001_add_online_payments`. Until then the page says that online payments are not set up, and everything else works.
- The scheduler and a queue worker have to run, as for the other regular work. The regular check is `App\Jobs\CheckOnlinePayments`.
- Real payments need the website on its real address with HTTPS. Payers can only be sent back to an address they can open.
- The addresses of the gateways are in `config/gateways.php`. Change one only when the official guide gives another; the names there can be set in `.env`.
- The attempts are in the table `plan_checkouts`, also the unfinished ones. When a madrasa is erased they stay with its payments.

## For developers

`app/Services/OnlinePayments.php` decides what counts, and nothing else does. A gateway is one class in `app/Services/Gateways` that starts a payment and asks about one (`GatewayDriver`), with `SendsNews` when it calls this server and `OpensWithForm` when its page wants a signed form. Add it to `App\Enums\OnlineGateway`. `PlanBilling::online()` writes the payment and moves the last day, under the same lock as every other step with plan money. The return address and the webhook are in `routes/api.php`, without a session: a form from another website comes without the session cookie, and a new session would sign the payer out.
