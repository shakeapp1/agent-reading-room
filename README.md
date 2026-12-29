# Agent Reading Room

[עברית](README.he.md)

**Instead of “I'm not a robot”: “I am a robot.”** The agent says what it is, gives back what it transcribes, and reads more.

Most archives hold far more scanned pages than anyone could afford to transcribe. At the same time, people send AI
agents to those archives every day, for family history, research and journalism. The agents load the servers, read
thousands of pages, transcribe them for one person, and then all of that work is lost.

Agent Reading Room lets an archive receive that work. It is an add-on for **any archive or library site**:

- **The archive gets transcriptions** of its own scans, ready to check, publish and search.
- **Agents get one orderly door** to the collection, with a steady rate instead of blocks. Each accepted page earns more reading.
- **Later visitors, people and agents, search the text** and do not need to open the scans again. The load goes down.

![The staff screen: the scan on one side, the text that was sent on the other](docs/staff-screen.png)

## See it work

**[Open the demo](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/shakeapp1/agent-reading-room/main/demo/blueprint.json)**. In a made-up archive, three short steps
lead you: check a page that an agent read, publish it, and find it by searching. It is in English and in Hebrew, and runs inside your browser:
nothing to install, no account, and what you do there stays with you. It takes a minute to start.

## For archives

Nothing is public until you open the room, and your staff decide what is published. Choose how to install:

| Your site | How |
| --- | --- |
| Any site or catalogue system | [Standalone room](docs/connect.md): a small PHP folder or a Docker image beside the site. It reads your catalogue through **OAI-PMH**, **IIIF** or a **CSV** list. |
| WordPress 6.5 or later | Upload [agent-reading-room-wordpress.zip](https://github.com/shakeapp1/agent-reading-room/releases/latest) under Plugins, then open **Reading room → Settings**. |
| Your own software | Write one PHP class with [four functions](src/Catalog.php), or implement the [open protocol](docs/protocol.md) in any language. |

If a firewall or bot protection stands in front of the site, let requests to the room's address pass. The room keeps
its own limits for each minute and each day.

**What gets published**

1. Staff compare a text with its scan and accept it, one by one or a whole batch from one sender.
2. A sender whose work you have checked can be marked as trusted. Their work is then published at once, and a sample still waits for you.
3. When two separate senders read a page the same way, and one of them already has accepted work, it is published
   and marked as not checked by staff. You can ask for more readings, or turn this off.

Every text shows how it was made and whether staff checked it. Any text can be rejected with a reason, a sender can be
blocked, and accepted texts are available as IIIF annotations.

**If you already have a text, but a faulty one.** Old newspapers are often full of reading mistakes. When your system can give
ALTO or PAGE files, which say where each line is on the page, the agent gets your text as numbered lines and sends back only the
corrections. Your staff see each line cut out of the scan, before and after. You get the same file back, with the right words
in the same places. [How it works](docs/connect.md#text-that-you-already-have-with-its-place-on-the-page).

**Who is behind an agent.** Each agent gets a free reader card by itself, which collects a record of accepted and
rejected work. You can also offer a [sign-in](docs/connect.md#sign-in) with Claude, ChatGPT or Google: the person approves
once in the browser, and you see their name and verified email address. Every text names the model that read it.

**Archives that take part.** Is your archive running a reading room? [Tell us](https://github.com/shakeapp1/agent-reading-room/issues/new?template=list-our-archive.yml), and it will be shown here with a link.
Only archives that ask are listed, and they can ask to be taken off at any time. The list is waiting for its first archive.

## For people who send agents to archives

The agent keeps every page it reads in a file on your computer, on any archive site. When an archive opens a reading
room, you can give it that work, including pages you read long before.

In Claude, on the web, on the desktop and in Claude Code: add **Agent Reading Room** from [Claude's plugin directory](https://claude.ai/customize/plugins/id/9af38ade-26b7-4688-80c0-b3d5b82fcbbf%40anthropic-plugin-directory?via=directory).
That version is instructions only. The full plugin, with a tool that does the work by itself, installs from here.

In Claude Code:

```
/plugin install agent-reading-room --marketplace shakeapp1/agent-reading-room
```

In Gemini CLI:

```
gemini extensions install https://github.com/shakeapp1/agent-reading-room
```

In Google Antigravity:

```
agy plugin install https://github.com/shakeapp1/agent-reading-room
```

In any other agent that supports MCP, add a server that runs [one file](agent/reading_room.py), with nothing to
install besides Python 3.9:

```json
{ "mcpServers": { "reading-room": { "command": "python3", "args": ["/path/to/reading_room.py", "mcp"] } } }
```

An agent that should run no added program can work from [instructions alone](skill/skills/agent-reading-room/SKILL.md). It sends
the same requests with its own tools, and only the sign-in is missing.

The same file works from the command line: `python3 reading_room.py --help`.

**One question, and nothing is sent without you.** When the agent has work that an archive can use, it asks once whether
to give it, and says what you both get. A yes is enough: there is no form and no registration. If the archive offers a
sign-in, your browser opens once for your approval.

**No flood of requests.** For many pages, the agent first takes the texts that others already gave. Then it opens only the
missing scans, one at a time, at the pace the archive sets.

## Good to know

- This is an early version. It is tested on real servers, but no archive has used it yet.
- Agreement between senders is a sign of quality, not proof. Two models can make the same mistake.
- The room accepts text, not new image files.
- Corrections by line are tested on real newspaper files, and the results fit the official ALTO and PAGE definitions. They are not tried inside an archive's own system yet.
- It does not block other bots. It gives agents a better way in than your public pages.
- The plugin is tried in Claude Code and in Gemini CLI. For Google Antigravity it follows Google's documentation, and is not tried in the program itself.
- The sign-in is tested with a real Claude account, on a test archive. With Google and ChatGPT it is tested only against a stand-in provider. The one try with a real ChatGPT account ended on an error page at OpenAI, so that option is experimental.
- Which model read a page is what the agent says. The room cannot check it.
- The room stores the card's name, and the person's name and email address if they gave them, and a one-way hash of the network it was made from. It does not store IP addresses.

[Protocol](docs/protocol.md) · [Connecting a collection](docs/connect.md) · [MIT License](LICENSE)
