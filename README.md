# Zydka Analytics

Zydka Analytics V0.9.1 is a minimal WordPress receiver, internal admin readout, and manual CSV export tool for proprietary listening analytics emitted by Zydka Player V0.6 on `louis94.com`.

The plugin receives player events, stores normalized raw events, creates or reuses a stream session, and validates one proprietary stream when a valid checkpoint is received.

## V0.9.1 - Release Hardening

V0.9.1 is a consolidation release for the internal Louis94 Verified Plays reporting workflow.

It includes:

```text
clean WordPress ZIP packaging
clear Atelier Zydka mention in the admin page
CSV export consolidation
admin-only export security validation
non-sensitive report context columns on the track summary export
no sensitive data exported
no player, manager, WooCommerce or theme changes
```

The admin page states that Zydka Analytics is developed by Atelier Zydka for louis94.com and keeps the internal proprietary reporting warning visible.

The track summary CSV includes non-sensitive context columns:

```text
report_source
system_name
developed_by
developed_for
plugin_version
report_type
```

Raw event and validated-listen exports remain focused on their existing data columns.

## V0.9.0 admin polish and CSV exports

V0.9.0 improves the internal admin page without changing the public receiver contract:

```text
Zydka Analytics > Overview
```

The page remains available only to users with `manage_options` and now displays:

```text
French admin labels
readable summary cards
duration formatting such as 30 s and 1 min 35 s
top 10 validated tracks
latest 20 received events
latest 20 validated listens
technical table status badges
manual CSV export buttons
```

Manual CSV exports are generated on demand through the WordPress admin only:

```text
zydka-analytics-events-YYYY-MM-DD.csv
zydka-analytics-validated-listens-YYYY-MM-DD.csv
zydka-analytics-track-summary-YYYY-MM-DD.csv
```

Exports require `manage_options` and a dedicated nonce. They do not export raw IP addresses, IP hashes, raw User-Agent values, User-Agent hashes, anonymous listener IDs, full metadata JSON, referrers, WooCommerce data, payment data, or public listener data.

This admin readout is intentionally simple. It does not add public tracking, public counters, charts, automatic exports, WooCommerce logic, or DSP/SACEM reporting.

## V0.8.0 admin overview

V0.8.0 added a first internal WordPress admin page:

```text
Zydka Analytics > Overview
```

The page is available only to users with `manage_options` and displays:

```text
total received events
total validated listens
distinct received tracks
last received event
last validated listen
top 10 validated tracks
latest 20 received events
latest 20 validated listens
technical table status
```

V0.8.0 did not include CSV exports. Manual admin CSV exports were added later in V0.9.0 and consolidated in V0.9.1.

## REST endpoint

```text
POST /wp-json/zydka/v1/streams/event
```

The endpoint is public and write-only so browser `sendBeacon` or `fetch` calls can post events without a WordPress login. The plugin does not expose a public statistics read endpoint.

## Accepted events

```text
play_started
play_30s_checkpoint
play_completed
play_stopped
license_cta_clicked
download_cta_clicked
```

Unknown event types are rejected with:

```json
{
  "success": false,
  "error": "invalid_event_type"
}
```

## Payload

Primary V0.6 test payload:

```json
{
  "event": "zydka_player_event",
  "event_type": "play_started",
  "schema_version": "1.1",
  "source": "zydka-player",
  "site": "louis94.com",
  "track_id": "test-track-v07",
  "track_title": "Test Track V0.7",
  "position_seconds": 0,
  "duration_seconds": 120,
  "page_url": "https://www.louis94.com/test-zydka-player/",
  "referrer": "",
  "session_token": "test-session-v07"
}
```

The receiver accepts both `position_seconds` and `playhead_seconds`, then stores the normalized value as `playhead_seconds`.

Priority:

```text
position_seconds
playhead_seconds
0
```

## Success responses

```json
{
  "success": true,
  "data": {
    "received": true
  }
}
```

Checkpoint with a new validation:

```json
{
  "success": true,
  "data": {
    "received": true,
    "validated": true
  }
}
```

## Tables

Activation creates:

```text
{prefix}zydka_stream_sessions
{prefix}zydka_stream_events
{prefix}zydka_validated_streams
```

The actual prefix follows the WordPress `$wpdb->prefix` value.

`track_id` is stored as `varchar(191)` so player track slugs such as `new-york-shit`, `lifes-a-bitch-arsenal-mix`, and `test-track-v07` are accepted.

`{prefix}zydka_stream_sessions` stores one server-side listening session per track/listener token where possible. It stores hashes for IP, User-Agent, and session token.

`{prefix}zydka_stream_events` stores normalized event rows and non-private metadata JSON.

`{prefix}zydka_validated_streams` stores one validation per `session_id + track_id` through:

```sql
UNIQUE KEY session_track_unique (session_id, track_id)
```

## Validation rule V0.7

A stream is validated when:

```text
event_type = play_30s_checkpoint
track_id exists
session_id exists
no validation already exists for session_id + track_id
```

For tracks shorter than 60 seconds, the server accepts validation when `playhead_seconds` is at least 50 percent of `duration_seconds`.

## Front endpoint injection

The plugin exposes both front-end compatibility globals:

```js
window.zydkaPlayerAnalyticsEndpoint = "/wp-json/zydka/v1/streams/event";
window.zydkaPlayerAnalytics = window.zydkaPlayerAnalytics || {};
window.zydkaPlayerAnalytics.endpoint = window.zydkaPlayerAnalyticsEndpoint;
```

This injection is non-blocking and does not require `zydka-player` to be active.

## Privacy

The plugin never stores raw IP addresses. IP addresses, User-Agent values, and session tokens are hashed with WordPress salts before storage.

The plugin does not store WooCommerce customer data, payment data, DSP data, SACEM data, Spotify data, Apple Music data, Deezer data, YouTube data, or public counters.

## Server installation and tests

### 1. Aller dans WordPress

```bash
cd /home/zivi5632/louis94.com
```

### 2. Verifier les plugins

```bash
wp plugin list | grep zydka
```

### 3. Activer le plugin

```bash
wp plugin activate zydka-analytics
```

### 4. Verifier les tables

```bash
wp db tables | grep zydka
```

Tables attendues:

```text
{prefix}zydka_stream_sessions
{prefix}zydka_stream_events
{prefix}zydka_validated_streams
```

### 5. Test `play_started`

```bash
curl -X POST https://www.louis94.com/wp-json/zydka/v1/streams/event \
  -H "Content-Type: application/json" \
  -d '{
    "event": "zydka_player_event",
    "event_type": "play_started",
    "schema_version": "1.1",
    "source": "zydka-player",
    "site": "louis94.com",
    "track_id": "test-track-v07",
    "track_title": "Test Track V0.7",
    "position_seconds": 0,
    "duration_seconds": 120,
    "page_url": "https://www.louis94.com/test-zydka-player/",
    "referrer": "",
    "session_token": "test-session-v07"
  }'
```

### 6. Test `play_30s_checkpoint`

```bash
curl -X POST https://www.louis94.com/wp-json/zydka/v1/streams/event \
  -H "Content-Type: application/json" \
  -d '{
    "event": "zydka_player_event",
    "event_type": "play_30s_checkpoint",
    "schema_version": "1.1",
    "source": "zydka-player",
    "site": "louis94.com",
    "track_id": "test-track-v07",
    "track_title": "Test Track V0.7",
    "position_seconds": 30,
    "duration_seconds": 120,
    "page_url": "https://www.louis94.com/test-zydka-player/",
    "referrer": "",
    "session_token": "test-session-v07"
  }'
```

### 7. Verifier les events en base

```bash
wp db query "SELECT id, track_id, event_type, playhead_seconds, received_at FROM {prefix}zydka_stream_events ORDER BY id DESC LIMIT 10;"
```

### 8. Verifier les validations

```bash
wp db query "SELECT id, session_id, track_id, listen_seconds, validation_rule, validated_at FROM {prefix}zydka_validated_streams ORDER BY id DESC LIMIT 10;"
```

### 9. Test anti-doublon

Relancer le meme `play_30s_checkpoint`, puis:

```bash
wp db query "SELECT COUNT(*) FROM {prefix}zydka_validated_streams WHERE track_id = 'test-track-v07';"
```

Resultat attendu:

```text
1
```

### 10. Test vrai player

Sur navigateur:

```text
https://www.louis94.com/test-zydka-player/
```

Console:

```js
window.zydkaPlayerAnalytics
```

ou:

```js
window.zydkaPlayerAnalyticsEndpoint
```

Resultat attendu:

```text
/wp-json/zydka/v1/streams/event
```

Puis lire une track, attendre 30 secondes, changer de track, et verifier:

```bash
wp db query "SELECT id, track_id, event_type, playhead_seconds, received_at FROM {prefix}zydka_stream_events ORDER BY id DESC LIMIT 20;"
```

### 11. Tester les exports CSV V0.9.1

Dans l’admin WordPress:

```text
Zydka Analytics > Overview
```

Cliquer sur:

```text
Exporter les événements reçus
Exporter les écoutes validées
Exporter le résumé par track
```

Les fichiers CSV doivent contenir uniquement les colonnes autorisées. Ils ne doivent contenir aucune IP brute, aucun hash IP, aucun User-Agent brut, aucun hash User-Agent, aucun anonymous listener ID, aucun referrer, aucune donnée WooCommerce et aucune donnée personnelle sensible.

## Rollback

Rollback simple:

```bash
cd /home/zivi5632/louis94.com
wp plugin deactivate zydka-analytics
```

Verifier:

```bash
wp plugin list | grep zydka
```

Les plugins suivants doivent rester actifs:

```text
zydka-player
zydka-player-manager
```

Les tables ne doivent pas etre supprimees automatiquement.

Database rollback is manual only:

```text
export SQL first
confirm deletion explicitly
drop tables manually only after backup
```

## V0.9.1 limits

This version does not provide:

```text
advanced dashboard
charts
automatic exports
public counter
WooCommerce integration
advanced fraud detection
multi-device tracking
SACEM or DSP recognition
```

Recommended commit:

```bash
git add wp-content/plugins/zydka-analytics
git commit -m "feat(zydka-analytics): add admin csv exports"
```
