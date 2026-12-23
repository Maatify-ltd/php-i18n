# Release Artifact Verification

From a Git checkout with PHP, Composer, tar, diff, and jq available, select the exact commit prepared for the release target and run:

```bash
bash scripts/ci/verify-release-artifact.sh <candidate-sha>
```

The script uses a clean checkout of the selected commit, builds Git and Composer archives, checks the extracted files, and records the target, full SHA, and exit status. While a target is being prepared, the Quality job runs the same procedure on its exact checkout. For a pull request, that is the GitHub integration commit containing the proposed changes and their current base. For a push to `main`, it is the pushed commit. The log retains the SHA and result. The script also adds synthetic credential, dependency, and development files to its disposable checkout and verifies that the resulting Composer archive matches the clean archive.

[check-release-archive.sh](../../scripts/ci/check-release-archive.sh) checks each extracted archive. It derives the required files from the candidate source: all runtime files, examples, schema files and documents, except the approved exclusions. Each one must be present with the same bytes, and relative links in the shipped documents must resolve. It also rejects prohibited files. The prohibited files include the assets that only govern development of this repository, such as agent instructions and pinned standards copies. They stay in Git and are excluded from both archives through `.gitattributes` and `composer.json`. `scripts/ci/test-release-verification.sh` covers the rejection cases and runs with `composer check:docs`.

The verifier runs the qualification-mode presentation check against both archives. The checkout documentation check also accepts a consistently recorded publication state, which requires separate external confirmation.

Release Artifact Verification has two parts. The script proves the mechanical part (`A`). The Lead judges the semantic part (`B`) and records acceptance. The candidate is not qualified until both parts pass on the same SHA.

## Obligation coverage

A failed check names its obligation. The identifiers come from Library Presentation Standard section 20.2.

| Obligation | Mechanical check (`A`) | Lead review (`B`) |
| --- | --- | --- |
| `RP-MANIFEST` | `check-release-presentation.php`: package name, no conflicting version, Persistence range | — |
| `RP-FILES` | `check-release-archive.sh`: required files and relative links in both archives | — |
| `RP-DIST` | `check-release-archive.sh`: prohibited files and equality with the candidate bytes. The local-file fixtures cover Composer exclusions | — |
| `RP-CL-STRUCT` | `check-release-presentation.php`: one undated target section in its required position | — |
| `RP-ID-TARGET` | `check-release-presentation.php`: artifact identity statements | The documents identify only this target as the artifact |
| `RP-INSTALL` | `check-release-presentation.php`: one exact install command and its availability condition | No earlier release appears as the current install target |
| `RP-SEC-LIFECYCLE` | `check-release-presentation.php`: SECURITY lifecycle statements | SECURITY separates the RC lifecycle from supported lines |
| `RP-NO-FALSE-PUB` | — | Nothing says that the target is published, latest or supported |
| `RP-TIME-SCOPE` | — | Facts about earlier versions are scoped to qualification |
| `RP-CL-SEMANTIC` | — | CHANGELOG allocation and the `[Unreleased]` boundary are correct |

The presentation check also searches for known wrong claims. Those searches help the reviewer and do not replace the Lead review.

## Evidence and acceptance

After every mechanical check passes, the script prints one JSON record with the package, target, SHA, mechanical results, and content hashes of both archives and their release-facing files. The hashes cover paths and bytes, so the same commit gives the same record. A second argument also saves the record to a new file:

```bash
bash scripts/ci/verify-release-artifact.sh <candidate-sha> release-evidence.json
```

Review the raw release-facing files of the exact candidate SHA on `main`. Record the verdicts and the reviewed SHA in the ordinary work record, then bind them to the evidence with the link to that record. Use `fail` for an obligation that did not pass:

```bash
php scripts/ci/release-evidence.php accept release-evidence.json <acceptance-record-url> \
    RP-ID-TARGET=pass RP-INSTALL=pass RP-SEC-LIFECYCLE=pass \
    RP-NO-FALSE-PUB=pass RP-TIME-SCOPE=pass RP-CL-SEMANTIC=pass > accepted-evidence.json
```

The command prints the SHA-256 of the accepted file. Add that value to the same work record and attach the file. Published Artifact Verification compares the file with that recorded value, so a later change to a verdict, link or hash is rejected. Do not commit the file, because a commit would change the candidate SHA. Any content change needs a new run and a new acceptance. Published Artifact Verification requires this file.

## After publication

Record the observed publication date and release link in the live CHANGELOG and update current availability and install instructions in README, SECURITY, `llms.txt`, the Package Reference and Usage Guide. Keep the released trees immutable. Use the separate [Published Artifact Verification](PUBLISHED_ARTIFACT_VERIFICATION.md) against the Packagist distribution.

At that transition, remove the completed qualification invocation from the Quality workflow. This was done for `1.0.0-rc.3`, whose qualified commit is `cfc242bf45f0ea27a0072a80a449e220c3a585d3`. The script still targets RC.3, so it rejects the live documents on `main`, which describe the published state. Set the next target before using it again. Keep the required integration and consumer checks on the current integration commit. Enable exact-candidate Release Artifact Verification again for the next target. Any retained historical archive check requires its published tag, independently recorded qualified SHA, verifier and checked-out content to match before execution.
