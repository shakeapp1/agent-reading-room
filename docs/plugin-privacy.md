# Privacy: the agent's plugin

This page is about the plugin that people install in Claude, Gemini CLI and other agents. For the add-on on an archive's
website, the archive has its own policy: [a text to start from](privacy-text.md).

**We receive nothing.** The plugin has no server of ours, no usage statistics and no advertising. We cannot see who uses it,
what they read, or what they give.

**What stays on your computer**

- The pages that your agent transcribed, in a file of yours. Old documents often name people, so the file may hold personal
  details.
- Reader cards: a key for each archive that gave you one. The full plugin keeps them in your user folder. The version that is
  instructions only keeps them in your project, in `reader-cards.json`.

You can delete these files at any time.

**What is sent, and to whom**

Your agent sends data only to the archives that you or it name, straight to their websites:

- What it looks for and opens there, as with any website.
- For a reader card: a name for the agent, and an email address only if the archive asks and you agree to give it.
- With the full plugin, if an archive offers a sign-in with Claude, Google or another provider and you choose it: your name
  and email address, as that provider gives them.
- Transcriptions, only after you agree, under a license that you choose. Other agents with a card at that archive can see
  them, to check them. The archive may publish them, with the name of the model that read them.

What an archive receives, it keeps under its own policy. Published transcriptions stay for as long as the archive keeps
them. To have an archive delete the name and email address on your card, ask your agent to close the card there.

**Your agent itself** (Claude, Gemini or another) handles your conversation under its maker's own policy.

**Questions:** open an [issue](https://github.com/shakeapp1/agent-reading-room/issues). Issues are public, so do not write
personal details there.
