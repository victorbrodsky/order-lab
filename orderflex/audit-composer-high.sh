#!/usr/bin/env bash
set -euo pipefail

# Ensure composer and php are installed
for cmd in composer php; do
  if ! command -v "$cmd" >/dev/null 2>&1; then
    echo "Error: '$cmd' is required but not installed." >&2
    exit 2
  fi
done

# Run composer audit (allow non-zero exit code when advisories are found)
set +e
AUDIT_JSON=$(composer audit --locked --format=json 2>/dev/null)
AUDIT_EXIT=$?
set -e

if [[ -z "$AUDIT_JSON" ]]; then
  echo "Error: composer audit failed to produce JSON output (exit code $AUDIT_EXIT)." >&2
  exit 2
fi

# Parse and filter using PHP (keeps only high & critical, ignores empty/null/low/medium)
echo "$AUDIT_JSON" | php -r '
$data = json_decode(stream_get_contents(STDIN), true);

if (!is_array($data)) {
    fwrite(STDERR, "Error: Failed to parse composer audit JSON.\n");
    exit(2);
}

$allowed = ["high", "critical"];
$matches = [];

foreach ($data["advisories"] ?? [] as $pkg => $advisories) {
    foreach ($advisories as $adv) {
        $severity = strtolower(trim((string)($adv["severity"] ?? "")));
        if (in_array($severity, $allowed, true)) {
            $matches[] = [
                "package"   => $pkg,
                "cve"       => $adv["cve"] ?? $adv["advisoryId"] ?? "N/A",
                "severity"  => strtoupper($severity),
                "published" => $adv["reportedAt"] ?? "N/A",
                "title"     => $adv["title"] ?? "N/A",
                "affected"  => $adv["affectedVersions"] ?? "N/A",
                "link"      => $adv["link"] ?? "N/A",
            ];
        }
    }
}

if (count($matches) === 0) {
    echo "✅ No high or critical vulnerabilities found.\n";
    exit(0);
}

echo "❌ Found " . count($matches) . " high/critical vulnerability(ies):\n";
foreach ($matches as $m) {
    echo "\n";
    echo "Package:   {$m["package"]}\n";
    echo "CVE/ID:    {$m["cve"]}\n";
    echo "Severity:  {$m["severity"]}\n";
    echo "Published: {$m["published"]}\n";
    echo "Title:     {$m["title"]}\n";
    echo "Affected:  {$m["affected"]}\n";
    echo "Link:      {$m["link"]}\n";
}

exit(1);
'
