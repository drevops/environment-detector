# Releasing

Follow this guide to release a new version of this project. It's for maintainers with the maintain or admin role on the repository, because only those roles can create a tag. To change the code, follow [`CONTRIBUTING.md`](CONTRIBUTING.md).

## 📦 What a release publishes

A release is a version tag and its release notes, with no assets attached. Composer installs the library from the tag through [Packagist](https://packagist.org/packages/drevops/environment-detector).

A version tag is 3 numbers with an optional suffix, such as `1.2.3` or `1.2.3-rc.1`. Leave out the `v` prefix, and tag a commit on `main`.

The `Draft release notes` workflow keeps a draft release up to date with every pull request merged into `main` and every commit pushed to it directly.

The repository's `tags` ruleset lets only the maintain and admin roles create, update or delete a tag. Published releases are immutable, so a released version stays as published.

## 🚀 Release a version

A release starts on the repository's **Releases** page. Publishing the draft release creates its tag.

To release a version:

1. On the **Releases** page, click **Edit** on the draft release. Without a draft, click **Draft a new release**.
2. Set the tag to the new version, such as `1.2.3`. Set the target to `main`.
3. Optional: Edit the release notes.
4. Delete any file attached to the draft. This project attaches none, and anyone with write access can add one.
5. Click **Publish release**. GitHub creates the tag.
6. Confirm that the release shows as immutable and that [Packagist](https://packagist.org/packages/drevops/environment-detector) lists the new version.

## 🔄 Change the release process

The maintainers decide how this project releases. To change where a release starts or to attach assets, add or change release workflows in `.github/workflows`.

When the process changes, update this guide in the same pull request as the workflow change. Keep these parts of the guide current:

- Where a release starts, and the commands or buttons that start it
- What each workflow publishes, and where
- The secrets and settings each workflow needs
- The checks that confirm a release worked

The [Scaffold release documentation](https://getscaffold.dev/ci/release) explains each release workflow in depth.
