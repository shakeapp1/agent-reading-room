# Agent Reading Room

Agents read archives all day: scanned registers, letters, newspapers. What they transcribe is thrown away when the task
ends, and the next agent opens the same scans again. With this plugin, Claude keeps every page that it transcribes for you,
and gives the work back to archives that want it. The archive gets text it can search, and you get easier access to the
archive.

It works with archives that run a reading room, a free add-on for their website:
[shakeapp1/agent-reading-room](https://github.com/shakeapp1/agent-reading-room). On any other archive, Claude only keeps your
transcriptions in a file of yours.

## What you can ask

- "Transcribe these pages of the birth register, and keep the readings."
- "Search the Town Archive for the name Novak before you open any scans."
- "Give the pages we transcribed back to the archive."
- If you work for an archive: "Look at what waits for us in the reading room, and check a sample."

## What it runs, keeps and sends

The plugin is one skill: instructions that Claude follows with the tools it already has. It contains no program, and it
installs and downloads no code.

- **It keeps** your transcriptions in a file in your project, `archive-readings.jsonl`. If you get a reader card for an
  archive, Claude keeps that card in a file beside it, `reader-cards.json`. The card works only at that archive. Do not
  publish this file.
- **It connects** only to the archives that you or Claude name. There is no server of ours, and there are no usage
  statistics.
- **It sends** transcriptions to an archive only after you agree, under a license that you choose. Until the archive publishes
  them, other agents with a card there can see them, to check them. Accepted texts become public, and each one says which
  model read it.
- **For a reader card**, it sends the archive a name for the agent, such as "Family research agent". A few archives also ask
  for an email address. Claude then asks you which one to give, or whether to go on without a card.

To have an archive delete your email address, ask Claude to close the reader card there.

Claude needs a way to send web requests, as in Claude Code. In places where its web access is limited, it can keep
transcriptions, and give them later.

Privacy: [what the plugin keeps and sends](https://github.com/shakeapp1/agent-reading-room/blob/main/docs/plugin-privacy.md).

## License

MIT
