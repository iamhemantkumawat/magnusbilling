# Voice broadcasting API permissions

Send an HMAC-signed form POST to `/index.php/{module}/{action}`. Include the matching
`module` and `action` in the signed fields and use the existing Magnus API nonce
and signing convention. Keep the key and signing secret on the portal server.

| Module | Actions | API key rights |
| --- | --- | --- |
| campaign | concurrencyLimit, voiceOptions, previewSpeech, runHistory, runDetails, runStatus | Read |
| campaign | quick (legacy campaign creation) | Create |
| campaign | quickPreview, startCampaign, testCampaign, pauseCampaign, resumeCampaign, stopCampaign | Edit |
| campaign | voiceTts | Edit and root account |
| ivr | previewSpeech | Read |
| sip | registrationDefaults | Read and administrator account |

For `quickPreview` and `startCampaign`, supplying `run_csv` also requires Create.
Supplying `run_phonebook` requires Read in addition to Edit. Use one source per request.
CSV starts still require `confirm_consent=1`. Existing group and controller checks
continue to apply. A signed request denied by the API action policy returns HTTP 403.

The API runs as the key's Magnus account. When using a shared service account,
NestJS must independently verify ownership of each campaign, run and contact list.
Do not expose root configuration through client routes.

Run `php tests/campaign-api-permissions.php` to check the permission matrix without
connecting to a database or starting any calls.

## Portal client ownership

Create a separate root-owned API key with the exact lowercase prefix `portal_` and a random suffix. Restrict its IP and grants. Keep it in NestJS. Existing admin keys remain privileged and reject the portal scope field. Never use an admin key as fallback.

For each request, NestJS must resolve the authenticated JWT subject through Prisma, reject missing mappings, build an allowlisted payload and set `portal_user_id` from the linked Magnus ID before signing. Never accept this value from Angular. The signing service is trusted to choose the client. Send a flat form body with module and action matching the route, no query parameters, files, cookies, rows wrappers or batch writes.

The client must be active. Client group rights and API grants both apply. Use campaign, phoneBook, phoneNumber and sip for single-record CRUD, campaignDashBoard and campaignReport for reads, and campaign/runHistory and campaign/runDetails for run reports. Include id_phonebook on contact saves and comma-separated id_phonebook_array for campaign lists. Use type_0 and the corresponding destination ID for forwarding. Root settings are excluded.
