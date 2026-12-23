# Release Artifact Verification

From a Git checkout with PHP, Composer, tar, diff, and jq available, select the exact commit prepared for `1.0.0-rc.3` and run:

```bash
bash scripts/ci/verify-release-artifact.sh <candidate-sha>
```

The script uses a clean checkout of the selected commit, builds Git and Composer archives, checks the extracted files, and records the target, full SHA, and exit status. The Quality job runs the same procedure on its exact checkout. For a pull request, that is the GitHub integration commit containing the proposed changes and their current base. For a push to `main`, it is the pushed commit. The log retains the SHA and result. The script also adds synthetic credential, dependency, and development files to its disposable checkout and verifies that the resulting Composer archive matches the clean archive.

[check-release-archive.sh](../../scripts/ci/check-release-archive.sh) holds the required files, the prohibited files and the byte comparison for each extracted archive. The prohibited files include the assets that only govern development of this repository, such as agent instructions and pinned standards copies. They stay in Git and are excluded from both archives through `.gitattributes` and `composer.json`. `scripts/ci/test-release-verification.sh` covers the rejection cases and runs with `composer check:docs`.

The verifier runs the qualification-mode presentation check against both archives. The checkout documentation check also accepts a consistently recorded publication state, which requires separate external confirmation.

Before publication, review the extracted presentation on the exact candidate SHA on `main`. Confirm that the README badges and installation command identify `1.0.0-rc.3`, that publication facts are scoped to qualification, that SECURITY identifies the RC lifecycle, and that CHANGELOG lists the prepared target under an undated heading. Record the semantic review together with the automated result.

## After publication

Record the observed publication date and release link in the live CHANGELOG and update current availability and install instructions in README, SECURITY, `llms.txt`, the Package Reference and Usage Guide. Keep the released trees immutable. Use the separate [Published Artifact Verification](PUBLISHED_ARTIFACT_VERIFICATION.md) against the Packagist distribution.

At that transition, remove the completed RC.3 qualification invocation from the Quality workflow. Keep the required integration and consumer checks on the current integration commit. Enable exact-candidate Release Artifact Verification again for the next target. Any retained historical archive check requires its published tag, independently recorded qualified SHA, verifier and checked-out content to match before execution.
