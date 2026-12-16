*******************************
CyberX releases and VPS updates
*******************************

CyberX MagnusBilling releases are built from the ``codex/campaign-v2`` branch of
``iamhemantkumawat/magnusbilling``. The official MagnusBilling repository is
an upstream source only. Production servers never download the official
``MagnusBilling8-current.tar.gz`` package.

Release safety
==============

The ``CyberX release`` GitHub Actions workflow:

* compiles all active ExtJS themes with the pinned Sencha Cmd version;
* verifies that backend and compiled frontend files are present;
* creates a deterministic release archive;
* publishes a SHA-256 checksum and machine-readable manifest;
* blocks normal releases unless the latest official ``source`` commit is an
  ancestor of the fork; and
* defaults manual releases to prerelease status for VPS testing.

The stable updater URL points to GitHub's latest non-prerelease release.
Consequently, publishing a prerelease cannot update a production server by
accident.

VPS updater
===========

``protected/commands/update2.sh`` is the supported MagnusBilling update hook.
Both update scripts run ``cyberx-update.sh``. Pushes to ``codex/campaign-v2``
publish a stable release after the checks pass. Run the updater manually
during a maintenance window. Previous custom installations with a mirror
in update2.sh should run cyberx-update.sh directly for the first upgrade.

Fresh Debian 13 VPS
===================

As root on a clean server, run::

  curl -fsSL https://raw.githubusercontent.com/iamhemantkumawat/magnusbilling/codex/campaign-v2/script/install.sh -o install.sh
  bash install.sh

Use a trusted HTTPS virtual host for the Webphone. The installer configures
Apache to proxy /mbilling/ws to Asterisk on loopback. Enable Hybrid on a
dynamic SIP account to ring the browser and softphone together. Existing
custom listeners and group permissions are preserved on upgrades. Verify
the proxy and restart Asterisk during maintenance if adding a new transport.
gTTS requires outbound Internet access.

Manual upgrades
===============

Verify the latest stable release without changing the server::

  /var/www/html/mbilling/protected/commands/cyberx-update.sh --check

Verify a specific prerelease::

  /var/www/html/mbilling/protected/commands/cyberx-update.sh \
    --check --tag cyberx-v2026.12.12-rc1

Install that prerelease on a test VPS::

  /var/www/html/mbilling/protected/commands/cyberx-update.sh \
    --tag cyberx-v2026.12.12-rc1

Install the latest stable release::

  /var/www/html/mbilling/protected/commands/cyberx-update.sh

The updater downloads the package, checksum, and manifest into a temporary
directory. It rejects invalid checksums, unsafe archive paths, missing runtime
files, and incomplete metadata before changing the installation. Files are
overlaid without deleting uploads or runtime data, and MagnusBilling's normal
database migration and permissions command runs afterward.

Set ``CYBERX_UPDATE_BACKUP=1`` to create an optional code-only snapshot before
installation. Database backups remain an operator responsibility because a
database migration cannot be safely reversed by restoring only application
files.

Upstream synchronization
========================

Official changes must first be merged into a review branch in the fork::

  git fetch upstream source
  git checkout -b sync/upstream-YYYYMMDD origin/source
  git merge --no-ff upstream/source

Resolve conflicts, run the release workflow through a pull request, and merge
the reviewed branch into ``source``. Then publish a prerelease and test it on
the VPS. Promote a tested build by running the workflow again with release
type ``stable``.
