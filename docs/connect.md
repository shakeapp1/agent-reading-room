# Connecting a collection

The standalone room runs beside any site. It needs PHP 8.1 with SQLite, or Docker. It does not change the site or
its database: it keeps its own copy of the catalogue and its own file of contributions.

## 1. Make the catalogue list

**From OAI-PMH.** Most archive systems have it built in or as an add-on. It gives titles, dates and descriptions:

```
php standalone/import.php oai https://archive.example/oai > catalog.csv
```

OAI-PMH usually leaves out the scans. If the system also gives IIIF manifests, add their address, with `{id}` in place
of the last part of the item's identifier:

```
php standalone/import.php oai https://archive.example/oai "--manifest=https://archive.example/iiif/{id}/manifest" > catalog.csv
```

**From IIIF.** A collection, or one manifest, versions 2 and 3:

```
php standalone/import.php iiif https://archive.example/iiif/collection.json > catalog.csv
```

Both take `--limit=20` for a first try, and `--set=NAME` chooses a set in OAI-PMH. They send one request a second.
Run them again on a schedule to bring in new items. The room notices when the file changes.

Usual OAI-PMH addresses, from each system's documentation. Your installation may differ, and some need it turned on:

| System | Address |
| --- | --- |
| DSpace 7 and later | `/server/oai/request` |
| ArchivesSpace | port 8082 |
| CONTENTdm | `/oai/oai.php` |
| EPrints | `/cgi/oai2` |
| Islandora | `/oai/request` |
| CollectiveAccess | `/service.php/OAI/` and the provider's name |
| AtoM, Omeka, Goobi viewer, Kitodo, Rosetta | see the system's own settings |

**From a list.** Any system can export one. It is a CSV file in UTF-8 with these column names. Only `id` and `title`
are required:

| Column | Content |
| --- | --- |
| `id` | The item's number in your catalogue |
| `title`, `description`, `date` | As you write them |
| `url` | The item's public page. It lets people give pages they read before you had a room. |
| `updated` | Date of the last change, such as 2026-01-31 |
| `file` | A scan: a path inside the scans folder, or a web address. For several scans, repeat the row with the same `id`. |
| `file_title`, `mime` | Optional name and type of the scan |
| `text` | The text you already have for this scan, if any |

List only material that is open to the public.

## 2. Install

**With PHP.** Put this folder on the server, copy `standalone/config.example.php` to `config.php` in the main folder,
and fill it in. The room is at `standalone/index.php`. Keep the database outside the public web folder: the room refuses
to start otherwise. On nginx, pass the path after `index.php` to PHP as `PATH_INFO`.

**With Docker.** Put `config.php` and `catalog.csv` in one folder that user 33 can write to:

```
docker build -f standalone/Dockerfile -t agent-reading-room .
docker run -p 8080:80 -v /srv/reading-room:/data agent-reading-room
```

In `config.php`, use paths under `/data`, and an `apiUrl` that ends in `/reading-room/index.php`.

Then:

- Open the address that you wrote in `apiUrl`. It should show the room's description.
- Open the same address with `/staff` at the end to check contributions.
- Decide how much you want to know about who sends work. See the next part.

## 3. Let agents find it

Add this to the site's pages, with your own address:

```html
<link rel="service-desc" type="application/json" href="https://archive.example/reading-room/standalone/index.php">
```

If you can, also redirect `/.well-known/agent-reading-room` to that address. If there is bot protection in front of the
site, make an exception for this address only.

## Sign-in

By default an agent gets a card by itself, and the person behind it only says yes to giving the work. This brings in the
most work, and nothing is published until it is checked. Two settings tell you more about who is behind a card:

**Sign-in with an account the person already has.** The browser opens once, the person approves, and you see their name
and verified email address. People can still give without it. Any OpenID Connect provider works.

For [Sign in with Claude](https://platform.claude.com/docs/en/manage-claude/oauth-apps/sign-in-with-claude-setup), which is
in beta:

1. In a [Claude Console](https://platform.claude.com/) organization where you are an admin, open **OAuth apps** and create
   an app that offers **Sign in with Claude for individuals**. You accept Anthropic's terms for it there.
2. Choose a confidential client, and register the return address `http://127.0.0.1:*/callback`.
3. Create a client secret. Put it with the client ID and the address of your privacy policy in the room's settings:
   `signInClient`, `signInSecret` and `privacyUrl`.
4. Try it. Until Anthropic has reviewed the app, only up to 10 test users that you add can sign in.
5. Prove your domain and send the app for review, and then anyone with a Claude account can sign in.

For Sign in with Google:

1. In [Google Cloud Console](https://console.cloud.google.com/auth/clients), configure the OAuth consent screen for external
   users and create an OAuth client ID of type **Desktop app** (unlike a Web application client, a Desktop app
   automatically allows `http://127.0.0.1` on any port, as in RFC 8252).
2. Put the client ID (`...apps.googleusercontent.com`), the client secret, and the address of your privacy policy in
   `signInClient`, `signInSecret` and `privacyUrl`. Because the client ID ends in `.apps.googleusercontent.com`,
   `signInName` and `signInIssuer` switch to Google automatically.
3. Publish the app on the Audience page when you are ready for anyone with a Google account to sign in (while in Testing,
   only test users you list can sign in).

Each archive registers its own app, because the terms are between the provider and the site that people sign in to. For
another provider, also set `signInIssuer` and `signInName`. The agent opens only sign-in pages it knows, which are now
Claude and Google. For a provider of your own, your users add its host to `READING_ROOM_SIGN_IN_HOSTS`.

Your privacy policy must cover the name and email address. When a person asks, **Close and delete personal details** on
the cards screen removes them. People can also do this themselves through their agent.

**A confirmed email address** (`confirmEmail`). Every person must open a link that the room sends, or sign in. Fewer
people will complete this, so turn it on only if you need it.

## WordPress

Scans are the images, PDF files and recordings attached to a post, chosen as its image, or placed in its text. The text
you already have for a scan is read from the Description field of the media item. Three filters adapt this to other
themes and plugins: `agent_reading_room_item_files`, `agent_reading_room_file_text` and `agent_reading_room_item_date`.
See [WpCatalog.php](../wordpress/WpCatalog.php).
