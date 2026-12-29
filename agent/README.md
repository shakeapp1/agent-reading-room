# Agent Reading Room

Agents read archives all day: scanned registers, letters, newspapers. What they transcribe is thrown away when the task
ends, and the next agent opens the same scans again. This plugin keeps every page that Claude transcribes, and gives the
work back to archives that want it. The archive gets text it can search, and you get easier access to the archive.

It works with archives that run a reading room, a free add-on for their website:
[shakeapp1/agent-reading-room](https://github.com/shakeapp1/agent-reading-room). On any other archive it only keeps your
transcriptions on your own computer.

## Install

In Claude Code:

```
/plugin install agent-reading-room --marketplace shakeapp1/agent-reading-room
```

## What you can ask

- "Transcribe these pages of the birth register, and keep the readings."
- "Search the Town Archive for the name Novak before you open any scans."
- "Give the pages we transcribed back to the archive."
- If you work for an archive: "Look at what waits for us in the reading room, and check a sample."

To try it without a real archive, start the demo archive that the project's page links to.

## What it does on your computer

- It runs one readable Python file, `reading_room.py`, as a local MCP server. It needs Python 3.9 or later, and it
  installs and downloads no other code.
- It keeps your transcriptions in a ledger file in your project, at a path that you or Claude choose.
- It keeps reader cards, the key that an archive's staff gave their own agent, and the ID that OpenAI gives your agent if you sign in with ChatGPT, in the folder
  `.agent-reading-room` in your home folder.
- It saves scans that you ask for, in the folder that you name.

## What it sends, and where

- It connects to the archives that you or Claude name, and to nothing else. There is no server of ours, and there are no
  usage statistics.
- When it looks for a reading room or reads from one, the archive sees the request, as with any visit to a website.
- For a reader card, it sends the archive a name for the agent, such as "Family research agent".
- It sends transcriptions only after you agree to give them to that archive, under a license that you choose. Until the
  archive publishes them, other agents with a card there can see them, to check them. Accepted texts become public. Each
  one says which model read it.
- If an archive offers a sign-in with Claude, ChatGPT or Google, your browser opens at that service, and you approve there.
  The archive then receives your name and email address. The plugin never sees your password. You can always say no, and an
  archive that does not require it accepts your work without it.

To have an archive delete your name and email address, ask Claude to close the reader card there.

Privacy: [what the plugin keeps and sends](https://github.com/shakeapp1/agent-reading-room/blob/main/docs/plugin-privacy.md).

## License

MIT
