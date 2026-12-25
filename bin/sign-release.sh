#!/usr/bin/env bash
# Signs the draft release the release workflow made for a tag, and publishes it.
#
#   bin/sign-release.sh v0.8.0
#
# Sites install an update only when its zip carries a signature of a key in
# Vfd_Updater::RELEASE_KEYS for that release, so this runs on the
# maintainer's computer with the key git signs commits with. It signs the zip
# it builds here from the tag, never bytes from GitHub, and replaces the
# draft's zip with it; the workflow's zip only has to hold the same files.
set -euo pipefail
cd "$(dirname "$0")/.."

tag="${1:?usage: bin/sign-release.sh vX.Y.Z}"
repo="CircleOneFI/circleone-datahub"
slug="circleone-datahub"
namespace="circleone-datahub-release"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT

if [ "$(gh release view "$tag" --repo "$repo" --json isDraft --jq .isDraft)" != "true" ]; then
	echo "$tag is not a draft release. A published release cannot be changed: release a new version." >&2
	exit 1
fi

commit="$(git rev-parse "$tag^{commit}")"
remote="$(git ls-remote origin "refs/tags/$tag^{}" "refs/tags/$tag" | tail -1 | cut -f1)"
if [ "$commit" != "$remote" ] || ! git merge-base --is-ancestor "$commit" main; then
	echo "$tag here ($commit) is not the pushed $tag ($remote) on main." >&2
	exit 1
fi

gh release download "$tag" --repo "$repo" --pattern "$slug.zip" --dir "$work/release"
git archive --format=zip --prefix="$slug/" --output="$work/local.zip" "$tag"
mkdir "$work/released" "$work/local"
unzip -q "$work/release/$slug.zip" -d "$work/released"
unzip -q "$work/local.zip" -d "$work/local"
if ! diff -r "$work/released" "$work/local" >/dev/null; then
	echo "The zip of the draft release differs from $tag built here. Not signed:" >&2
	diff -rq "$work/released" "$work/local" >&2 || true
	exit 1
fi

key="$(git config --get user.signingkey)"
case "$key" in
	ssh-*) printf '%s\n' "$key" > "$work/key.pub" ;;
	*) cp "${key/#\~/$HOME}" "$work/key.pub" ;;
esac
signer="$(git config --get gpg.ssh.program || echo ssh-keygen)"
# No extension: ssh-keygen appends .sig, some signers replace the extension.
cp "$work/local.zip" "$work/payload"
"$signer" -Y sign -n "$namespace-$tag" -f "$work/key.pub" "$work/payload"
mkdir "$work/upload"
cp "$work/local.zip" "$work/upload/$slug.zip"
mv "$work/payload.sig" "$work/upload/$slug.zip.sig"

# Check the signature as the plugin does, with the keys the tag trusts.
git show "$tag:includes/class-vfd-updater.php" > "$work/updater.php"
if ! php -r 'define( "ABSPATH", "/" ); require $argv[1]; exit( Vfd_Updater::verify_signature( $argv[2], (string) file_get_contents( $argv[3] ), Vfd_Updater::RELEASE_KEYS, $argv[4] ) ? 0 : 1 );' "$work/updater.php" "$work/upload/$slug.zip" "$work/upload/$slug.zip.sig" "$tag"; then
	echo "The plugin would refuse this signature: is your key in Vfd_Updater::RELEASE_KEYS?" >&2
	exit 1
fi

gh release upload "$tag" "$work/upload/$slug.zip" "$work/upload/$slug.zip.sig" --repo "$repo" --clobber
gh release edit "$tag" --repo "$repo" --draft=false --latest
echo "Published $tag with its signature."
