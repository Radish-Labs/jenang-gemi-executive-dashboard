# Accounts for the Zero Foods Dashboards

One account per person, for Executive, Store Ops, Marketing and the admin pages of jenanggemi.com. Everybody signs in with
email and password, once, and again after 90 days. The accounts live in Executive, on **Settings → Accounts** (`/accounts/`).
Radish Labs and EZkart have their own logins and are not part of this.

## Tiers

A tier belongs to an account. Going up or down changes the tier of the same account, so nobody needs a second one.

| Tier | What it gives |
|---|---|
| Master | Always everything. Switches the accounts on and off, and makes Admins and Masters. |
| Admin | What is ticked, from the same list as Staff. The tier unlocks two more: **Team accounts** (invite Staff and change what they may do) and **Settings** (marketplace connections, API health, website orders). |
| Staff | Only what is ticked, for each dashboard, and in Marketing for each brand. |

Several people can be Master. Nobody can take the tier from themselves or archive themselves, so one Master always stays.

## Trusted steps

These were behind the Branch login before. Each is a permission of its own, so somebody can be trusted with one of them without
becoming a Master:

| Permission | Where | What |
|---|---|---|
| Remove orders | Store Ops | Remove an order from the list, repair the history of a finished order |
| Approve SKUs | Executive | Approve mappings, hide, restore and delete SKUs, change locked fields and past costs |
| Pickup rules | Executive | Change the automatic pickup rules, change a booked pickup |
| Partner passwords | Executive | Set the password of a partner, create reset keys |

Masters have all of them, Admins and Staff only with a tick. The steps that cannot be undone ask for the person's own password
once more. In Executive, a Master can also type their password on the screen of somebody else, and all of these steps are open
there for 12 hours.

An Admin can only give permissions that they have themselves, and cannot take away what they do not have. An Admin can send a login
link to any Staff account, and whoever opens the link chooses its password. So make only people Admin whom you trust with that.

Two things are for Masters only: Big Set, and connecting an assistant.

## The list of permissions

`staff-access.php` has the list (`jg_access_areas()`), with the words for the accounts page and for the "i". It also says what
each page and each API of Executive needs. An API that is not in that list is open for Masters only, and
`tests/staff-accounts-test.php` fails until somebody adds it.

Marketing turns the levels into its roles: Look = Viewer, Write = Creator, Publish = Approver, Social accounts = Manager.
"See profit" is separate.

## Change over

1. Put the new versions online: Executive first, then Store Ops and Marketing. Nothing changes yet. Everybody signs in as
   before. The website can follow at any time: it works with the new login without its new version too. After every update of
   the website, open **Affiliate profiles** in Executive once. That writes the pages of the affiliates again.
2. In Hostinger's File Manager, open the folder of Executive, then `data`. Make the file `setup-code.txt` with any sentence of
   your own, at least 12 characters.
3. Open `https://admin.jenanggemi.com/accounts/setup/`. Type the sentence, your name, your email and a new password. This is
   your own account, with the Master tier. The file is deleted by itself.
4. On the accounts page, invite the people from Store Ops with their email addresses, and everybody else with **Invite**. Each
   of them gets a login link and chooses a password. If an email does not arrive, copy the link and send it by WhatsApp.
5. Wait until everybody has opened the link and the dashboards that you use are green on the accounts page.
6. **Switch on.** Within a minute, every dashboard asks for email and password, once. The old codes and PINs stop working.
   Shared logins such as Admin-All stop too.

**Back:** on the accounts page, open the line "Everybody signs in with their own account" and press **Go back to the old
login**. All dashboards follow within a minute, and no account is lost.

**If Executive cannot be reached at all**, one dashboard can go back alone: `'staff_accounts' => 'off'` in `config.runtime.php`
of Executive, Store Ops or the website, and `ACCOUNTS_URL=off` in the settings of Marketing.

**A Master who forgot the password:** another Master sends a login link. If there is no other Master, repeat steps 2 and 3 with
a new sentence. The page then gives the account with your email address a new password.

## What ends a sign-in

- 90 days after it began. Using it does not make it longer, and all dashboards end at the same moment.
- Archiving the account, on every dashboard and every device within about a minute. The history keeps the name.
- "Sign out" on any dashboard, for this browser. "Sign out everywhere" on the accounts page.
- The browser losing its cookies.

Nothing else does: no release, no restart, no clean-up of PHP sessions, no new password, no sign-in on another device, and no
outage of Executive. While Executive cannot be reached, whoever is signed in works on. New sign-ins have to wait.

## How it works

- Executive has the tables `jg_staff_*` in its database. A sign-in is one row with a fixed end.
- A dashboard sends the browser to `/accounts/sign-in/` and gets back a code that works once, within a minute, in that browser
  only. It exchanges the code with Executive (`/api/staff-login/`) for a pass: a cookie that Executive has signed, with the
  person, the levels and the end.
- `staff-pass.php` reads the pass without asking anybody, and asks Executive about once a minute whether it still counts. Only a
  clear "no" ends it. No answer changes nothing.
- `staff-pass.php` is the same file in Executive, Store Ops and the website (`admin/` and `public/`). Change it here and copy it.
  Marketing has the same in TypeScript, in `server/modules/staff/`.
- Executive opens the machine address of the website with a pass of its own that is good for two minutes. It has nothing to do
  with anybody's password.
- Wrong tries count for each browser and address, so a stranger who guesses does not lock our people out.

## Settings

All of them are optional, in `config.runtime.php`, which is not in Git:

| Name | What |
|---|---|
| `accounts_setup_code` | Instead of the file `data/setup-code.txt` |
| `accounts_mail_from` | Sender of the invitations. Without it: `no-reply@jenanggemi.com` |
| `accounts_url` | In Store Ops and the website: another address of Executive, for a test copy |
| `staff_apps` | In Executive: other addresses of the dashboards, for a test copy. The website's admin pages are not online, so the accounts page leaves them out. `'staff_apps' => ['website' => ['shown' => true]]` shows them |
| `staff_accounts` | `'off'` brings the old login back on this dashboard alone |

## Test

`php tests/staff-accounts-test.php` needs no network and no live database.
