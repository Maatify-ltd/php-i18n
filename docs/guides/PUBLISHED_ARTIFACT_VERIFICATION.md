# Published Artifact Verification

After an exact RC becomes externally available, run verification with PHP, Composer, Git, curl, tar, diff, and jq on a trusted executable search path. Obtain the qualified SHA, the accepted evidence file and its recorded SHA-256 from the retained [Release Artifact Verification](RELEASE_ARTIFACT_VERIFICATION.md#evidence-and-acceptance) record, independently of the local release tag.

For the published RC.2 and its historical exact Persistence RC allowance:

```bash
bash scripts/ci/verify-published-artifact.sh v1.0.0-rc.2 2b449274e4017ea3a1be98feaf00639daeadbc6b
```

For the published RC.3, save the accepted evidence file from its [work record](https://github.com/Maatify-ltd/php-i18n/issues/28#issuecomment-7991231225) and pass the recorded qualified SHA and file SHA-256:

```bash
bash scripts/ci/verify-published-artifact.sh v1.0.0-rc.3 cfc242bf45f0ea27a0072a80a449e220c3a585d3 <accepted-evidence-file> ff9b1d2ce11420b28c44e2f9e4d592a6ca7f7665389f0bc662eae8c14ff0cdbe
```

RC.1 and RC.2 take no evidence file because they were qualified before it existed. From RC.3 onward, the verifier checks the file against its recorded SHA-256, then the target, the SHA, every mechanical result and every Lead verdict before it contacts Packagist. It also recomputes the Git archive hashes. Packagist serves the GitHub archive of the tag, so the Git archive is the qualified representation, whatever the installation returns.

The clean consumer requests I18n with `@RC` and resolves Persistence within the Stable `^1.1` dependency range. The only special case is the earlier release that records an exact Persistence RC constraint.

The verifier expands Packagist’s minified metadata and requires one record for the target’s Composer version identity. It checks the exact release tag and both source and dist references against the qualified Git SHA. It installs through a clean temporary Composer root with `minimum-stability: stable` and verifies one installed I18n record, its actual dist mode, and the resolved Persistence version. It verifies that the I18n RC archives contain regular files and directories, checks the required files, and compares the complete installed contents with the qualified Git archive. From RC.3 onward, it also runs the archive check from Release Artifact Verification on the installed dist, which rejects repository-development governance files. It also checks production autoload and reports cleanup.

Retain the command output with the qualified SHA. It records the Composer version, approved repository settings, isolated root stability settings, the effective `--prefer-install=dist` override, and the observed installation mode. Composer authentication settings are omitted from the configuration record. The working directory and local Composer state are removed on exit.

The Lead already reviewed the presentation during Release Artifact Verification. Matching content delivers that same presentation, so this step adds no new semantic review. Independently retain consumer-harness evidence for runtime behavior and confirm current exact-version availability before updating live documentation.

## Failure causes

A failed run reports `publication-integrity=NOT-PASS` with one cause:

| Cause | Meaning | Next step |
| --- | --- | --- |
| `evidence` | The tag, SHA or accepted evidence is missing or inconsistent | Recover the retained evidence. Do not create a new acceptance for the published version |
| `channel` | The qualified content is intact, but Packagist metadata or the installed dist differs | Correct the channel and run the verification again |
| `content` | The published content itself is defective | Prepare a new exact release |
| `undetermined` | The cause is not known, for example after a network or installation failure, or when a check itself could not run | Investigate. The result stays NOT PASS |

## Recorded result for v1.0.0-rc.3

The [verification record on issue #28](https://github.com/Maatify-ltd/php-i18n/issues/28#issuecomment-7991296759) reports `publication-integrity=PASS` on 2026-12-23. A clean Composer project installed the exact Packagist dist with Persistence `v1.2.0`. The installed content matches the qualified commit `cfc242bf45f0ea27a0072a80a449e220c3a585d3` and its accepted evidence.

The Consumer Verification Harness passed **68/68 checks** in two clean runs on PHP **8.4.29** and **8.6.1** in [CI on the same commit](https://github.com/Maatify-ltd/php-i18n/actions/runs/51309056550). Those runs installed the package from a repository path, not from Packagist.

## Recorded result for v1.0.0-rc.2

The [verification record on PR #20](https://github.com/Maatify-ltd/php-i18n/pull/20#issuecomment-6882765826) confirms exact Packagist dist installation with the new Persistence RC, a match to the tagged archive, and correct release presentation.

The Consumer Verification Harness passed **65/65 checks** on MySQL Community Server **8.4.9** with both PHP **8.4.27** and **8.5.12**. Each clean Composer project installed `maatify/php-i18n v1.0.0-rc.2` and `maatify/php-persistence v1.0.0-rc.1` through Packagist dist with `minimum-stability: stable` and no PHP platform override. Both runs produced identical output. See the [MySQL verification record on PR #20](https://github.com/Maatify-ltd/php-i18n/pull/20#issuecomment-6883293863).

## Recorded result for v1.0.0-rc.1

- **Installation and identity — PASS.** On 2026-11-14, Composer 2.10.2 resolved the exact version through Packagist in a clean project with an isolated home and cache. The effective CLI preference was `--prefer-install=dist` and installed metadata confirmed `installation-source=dist` at `vendor/maatify/php-i18n`.
- **Archive and installed content — PASS.** Source and dist both referenced `1f19ffa012b8d967c9717f7c1269aed5a1340081`. The resolved dist was a ZIP from [the exact GitHub zipball](https://api.github.com/repos/Maatify-ltd/php-i18n/zipball/1f19ffa012b8d967c9717f7c1269aed5a1340081). All 209 installed files matched the tagged Git archive. Required consumer assets were present and the public translation service loaded through production autoload.
- **Release presentation — NOT PASS.** The installed README, SECURITY policy, CHANGELOG, and `llms.txt` describe the RC as unpublished without limiting those claims to qualification time. Correct the distributed documentation in the next authorized release. Preserve the existing tag and distributed artifact.

**Overall Published Artifact Verification — NOT PASS.** The exact RC remains published and installable. It resolves `maatify/persistence:v1.4.0`, which Composer reports as abandoned.
