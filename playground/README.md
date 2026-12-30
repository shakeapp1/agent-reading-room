# Self-contained Playground demo (proposal)

The ordinary production plugin ZIP intentionally excludes `demo/`. The demo
seeds a fictional archive, so never install this package or run its seed on a
real archive site. Instead, use a new, disposable WordPress Playground.

This directory contains a candidate Blueprint bundle built from the v0.6.0
source commit `9bfa82f9b3063ff11d6b1194d394f092bbe77d95`. It includes the
demo-only plugin ZIP and a Blueprint that uses a bundled resource, avoiding
a runtime GitHub checkout. The normal build in `tests/build.sh` is unchanged.

## Build and inspect

```sh
python3 tests/build-playground.py 9bfa82f9b3063ff11d6b1194d394f092bbe77d95 build/agent-reading-room-playground.zip
unzip -t build/agent-reading-room-playground.zip
npx @wp-playground/cli@3.1.73 run-blueprint --blueprint=./build/agent-reading-room-playground.zip
```

The checked-in bundle has SHA-256
`1a9ec5605eae76a8b0b0314f7bd2a6532121bbd062e4c1c99ab6d48e8fe46811`.
The local rebuild has the same Blueprint and the same 56 plugin file
contents; archive metadata can differ.

## Validation and release checklist

- [x] ZIP integrity, bundled resource path, seed and all demo fixtures.
- [x] WordPress Playground CLI starts the bundle. A local snapshot confirmed
  11 published fictional posts, English/Hebrew scans in uploads,
  and seeded demo state with three reader cards.
- [ ] Test the candidate public ZIP URL in a fresh browser: it must be
  downloadable without login and usable by Playground (CORS).
- [ ] Complete the example: resolve the 112/172 house number, accept and
  publish, search Molnar, then repeat with Hebrew. Test on a phone.
- [ ] After acceptance, host the versioned ZIP at a public immutable URL,
  update both READMEs and leave the production plugin ZIP unchanged.

See [WordPress Playground's Blueprint bundles documentation](https://developer.wordpress.org/playground/blueprints/bundles/).
