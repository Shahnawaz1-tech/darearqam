# Addresses of madrasas

How a madrasa gets an address of its own, and what the server needs for it.

## What it does

`PLATFORM_DOMAIN` in `.env` switches it on. While it is empty, nothing changes: every madrasa is at `/m/name`
and everyone signs in at the one address.

With `PLATFORM_DOMAIN=example.com`:

| Address                                                                       | What opens                                                                     |
| ----------------------------------------------------------------------------- | ------------------------------------------------------------------------------ |
| `example.com`, `www.example.com`                                              | The platform: its own pages, `/platform`, and sign-in for everyone, as before  |
| `name.example.com`                                                            | That madrasa's website and sign-in. `name` is the "web address" of the madrasa |
| A domain of the madrasa, e.g. `jamia-example.com` and `www.jamia-example.com` | The same, once the owner has proved the domain is theirs                       |
| Any other host name                                                           | "Not found". No page, no sign-in                                               |

At a madrasa's address:

- only its own people can sign in, and people it has invited. Others are told to use their own madrasa's address, and
  only after the right password;
- somebody who belongs to several madrasas sees only this one;
- `/platform`, the software page and the legal pages go to the main address;
- a closed website shows the sign-in page, never the website of another madrasa;
- a suspended madrasa stays closed.

The host name only _finds_ a madrasa. What someone may do there is still decided by their membership, as everywhere.
Codes printed on certificates and ID cards always use the main address, because a madrasa may change its own.

## Setting up the server

1. **DNS of the platform's domain.** An `A` record for `example.com`, and one for `*.example.com`, both with the
   server's number address. Names that have their own record, such as `mail.example.com`, are not affected.
2. **Certificate.** One for `example.com` and `*.example.com`. A wildcard certificate needs the DNS check of the
   certificate authority (with Let's Encrypt: the `dns-01` challenge).
3. **Web server.** The site must accept all of these names. nginx: `server_name example.com *.example.com;`. For domains
   of madrasas, add each name, or make this site the default one. Pass the original `Host` header if there is a proxy.
4. **`.env`**

    ```
    APP_URL=https://example.com
    PLATFORM_DOMAIN=example.com
    ```

    Leave `SESSION_DOMAIN` empty: a sign-in then stays at one address and is not sent to the others.

5. `php artisan config:cache` where the configuration is cached, and restart the queue workers.

The hosting must allow a wildcard name. Some shared hosting does not.

## A domain of a madrasa's own

On `/platform/domains` (only for the owner of the platform):

1. **Add a domain.** It is only written down.
2. **Connect** shows a DNS record of the type `TXT`, `_madrasa-verify.jamia-example.com`, with a value that is different
   for every domain. Whoever looks after the domain adds it, and points the domain to the server: `CNAME` for the
   `www.` name, `A` for the bare one.
3. Get a certificate for the name on the server. The application does not do this.
4. **Check the record.** When it is right, the domain opens the madrasa.
5. **Use as main address**, after opening it once in a browser. Links and search engines then use the domain. The
   address under the platform keeps working.

A domain is checked once. If a madrasa gives its domain up, remove it from the list.

## Trying it on this computer

Browsers open every name ending in `.localhost` on the computer itself, so no change to the `hosts` file is needed:

```
APP_URL=http://platform.localhost:8147
PLATFORM_DOMAIN=platform.localhost
```

With Laragon and a name such as `darearqam-management.test`, each madrasa needs a line in
`C:\Windows\System32\drivers\etc\hosts`, for example `127.0.0.1 name.darearqam-management.test`, and the Apache site
needs `ServerAlias *.darearqam-management.test`.
