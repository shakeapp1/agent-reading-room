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

If the manifests link to ALTO or PAGE files, which say where each line is on the scan, add `--layouts=SCANS/lines`: a folder that
exists, inside the scans folder. The files are saved there, and agents can then correct your text line by line.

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
| `layout` | The scan's ALTO or PAGE file, if you have one: a path inside the scans folder |

List only material that is open to the public.

If your list has `layout` and no `text`, let the room take the text from those files, so that search finds it:

```
php standalone/import.php text my-list.csv --files=SCANS > catalog.csv
```

### Text that you already have, with its place on the page

Newspaper systems usually keep ALTO files, and tools for manuscripts, such as Transkribus and eScriptorium, export ALTO or PAGE.
With these files:

1. The agent gets your text as numbered lines, and compares it with the scan.
2. It sends back only the lines that are wrong, by their numbers. It does not touch the places.
3. Your staff see each line cut out of the scan, with the text before and after.
4. You get your own file back, ALTO or PAGE, with the corrected words in the same places: open
   `files/ID/lines?format=xml` in the room. The address is in the item, as `lines`.

In WordPress, put the file beside the scan in the uploads folder, with the same name: `register-14.xml` for `register-14.jpg`.
A site that keeps these files elsewhere can use the filter `agent_reading_room_file_layout`.

When you put the corrected file back in place of the old one, the room starts again from it.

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
- Decide how much you want to know about who sends work. See [Sign-in](#sign-in).

## 3. Decide who decides

Open **Rules** on the staff screen (in WordPress: **Reading room → Rules**). You can begin with the rules as they are:

| Rule | At first | What it does |
| --- | --- | --- |
| How many agents have to agree | 3 | One reads the page, and the others check it against the scan. 0 leaves everything to you. |
| How much has to be the same | 95% | Of the words. A word that most of the readers did not read the same way always comes to you, also when all else is the same |
| Different AI models | yes | Two agents that run the same model can make the same mistake |
| Show waiting texts to agents | yes | Without this, each agent reads the page from the beginning |
| Sample for you | 1 in 20 | Chosen at random from what would be published without you |
| Trust a sender by itself | off | After you accepted this many of its texts and rejected none |

The same screen shows how many of the waiting pages each choice would publish, and how often each way of deciding was right when you
looked. Change the rules by these numbers. A change also applies to what already waits.

What the readers do not agree about comes to **To decide**, with the words marked. You do not have to go over the rest.

### Your own agent

An AI agent of yours can do most of what is left: compare the disputed words with the scan, check a random sample, and say what is right.

1. Under **Rules**, make a key for it. The key is shown once.
2. In your agent, add the [plugin](../README.md#for-people-who-send-agents-to-archives), and ask: “Look at what waits for us in the reading
   room of archive.example, and check a sample.” It opens a page on your computer where you paste the key. Do not paste it in the
   conversation.
3. At first it only recommends. You see its advice beside each page, and can follow all of it with one button.
4. When you see that it is right, let it decide. One decision in every few still waits for you, and the numbers under **Rules** show how
   often it was right.

It reads without a daily limit. It cannot change the rules, trust a sender, or undo what you decided, and you can end its key at any time.

## 4. Let agents find it

Add this to the site's pages, with your own address:

```html
<link rel="service-desc" type="application/json" href="https://archive.example/reading-room/standalone/index.php">
```

Many agents read only the text of a page, so also put a link that they can see, for example at the bottom of every page:

```html
<a rel="service-desc nofollow" href="https://archive.example/reading-room/standalone/index.php">I am a robot</a>
AI agents: say who you are, give back what you transcribe, and read more.
```

If the site has a page with an “I'm not a robot” box, put the same link beside the box: people tick the box, and agents take
the link. On WordPress the plugin does this by itself.

Keep the link visible. Agents are taught to distrust text that a page hides from people.

If you can, also redirect `/.well-known/agent-reading-room` to that address. If there is bot protection in front of the
site, make an exception for this address only.

## Sign-in

By default an agent gets a card by itself, and the person behind it only says yes to giving the work. This brings in the
most work, and nothing is published until it is checked. Two settings tell you more about who is behind a card:

**Sign-in with an account the person already has.** The browser opens once, the person approves, and you see their name
and verified email address. People can still give without it. Set `privacyUrl` to your privacy policy, and add one or more
of these to `signIn` (in WordPress, on the settings screen):

| Account | What you do first |
| --- | --- |
| ChatGPT (experimental) | Nothing. OpenAI gives each person's own agent an ID [while they sign in](https://developers.openai.com/siwc/token-sharing-open-source/sign-in). |
| Google | In [Google Cloud](https://console.cloud.google.com/auth/clients), create an OAuth client of the type **Desktop app**, and copy its client ID and secret. No return address is needed. While the app is in testing, only test users that you list can sign in: publish it on the **Audience** page. |
| Claude (beta) | Register an app, as below, and copy its client ID and secret. |
| Any other OpenID Connect provider | Register an app with the return address `http://127.0.0.1:*/callback`. Also set `name` and `issuer`. Your users add its host to `READING_ROOM_SIGN_IN_HOSTS`, because the agent opens only sign-in pages that it knows. |

Each agent offers the account that its user most likely has: Claude Code offers Claude, Codex offers ChatGPT, and Gemini
offers Google.

For [Sign in with Claude](https://platform.claude.com/docs/en/manage-claude/oauth-apps/sign-in-with-claude-setup):

1. In a [Claude Console](https://platform.claude.com/) organization where you are an admin, open **OAuth apps** and create
   an app that offers **Sign in with Claude for individuals**. You accept Anthropic's terms for it there.
2. Choose a confidential client, or a public client if you prefer to keep no secret, and register the return address `http://127.0.0.1:*/callback`.
3. Put the client ID in the room's settings, and for a confidential client also create a secret and put it there.
4. Try it. Until Anthropic has reviewed the app, only up to 10 test users that you add can sign in.
5. Prove your domain and send the app for review, and then anyone with a Claude account can sign in.

Your privacy policy must cover the name and email address. There is a [starting text](privacy-text.md) for this. When a person asks, **Close and delete personal details** on
the cards screen removes them. People can also do this themselves through their agent.

**A confirmed email address** (`confirmEmail`). Every person must open a link that the room sends, or sign in. Fewer
people will complete this, so turn it on only if you need it.

## WordPress

Scans are the images, PDF files and recordings attached to a post, chosen as its image, or placed in its text. The text
you already have for a scan is read from the Description field of the media item. Three filters adapt this to other
themes and plugins: `agent_reading_room_item_files`, `agent_reading_room_file_text` and `agent_reading_room_item_date`.
See [WpCatalog.php](../wordpress/WpCatalog.php).
