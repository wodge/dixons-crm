# Dixons CRM – starter

Funeral case management for Dixons Funeral Service on Drupal 11: funerals,
family contacts, supplier bookings (vehicles, officiants, crematoria and so
on), an at-a-glance dashboard, and itinerary and driver-sheet PDFs.

```
recipes/dixons_crm/            Drupal recipe: content types, fields, displays, staff role
web/modules/custom/dixons_crm/ Custom module: dashboard, checks, clash detection, PDFs
scripts/dixons-sample-data.php Sample TEST data and a smoke test
```

**Status: first draft and untested.** It was written without access to a
running Drupal. Every PHP file lints and every config dependency resolves, but
the first `recipe` run in DDEV is the real test.

## Set up in DDEV

```bash
mkdir dixons-crm && cd dixons-crm
ddev config --project-type=drupal11 --docroot=web
ddev start
ddev composer create-project drupal/recommended-project:^11
ddev composer require drush/drush
ddev drush site:install standard --account-name=admin -y

# Copy recipes/, scripts/ and web/modules/custom/dixons_crm from this starter
# into the project root, then:
ddev composer require drupal/paragraphs drupal/inline_entity_form:^3 dompdf/dompdf:^3
```

### Private files (do this before applying the recipe)

Every upload field (photos, documents, booking confirmations) uses the
private file system. Personal data about families must never be web-readable.

```bash
mkdir -p private
echo "\$settings['file_private_path'] = '../private';" >> web/sites/default/settings.php
ddev drush cr
```

Add `/private` to `.gitignore`.

### Apply the recipe

```bash
ddev drush recipe /var/www/html/recipes/dixons_crm
# or, with core's script:
ddev exec -d /var/www/html/web php core/scripts/drupal recipe ../recipes/dixons_crm
ddev drush cr
```

### Try it

```bash
ddev drush php:script scripts/dixons-sample-data.php
ddev drush uli
```

The script reports whether the overlapping hearse booking was refused and
lists what's outstanding for the test funeral. Then open `/crm`.

### Staff accounts

```bash
ddev drush user:create abi --mail="abi@example.com"
ddev drush user:role:add funeral_staff abi
```

## How it fits together

| Content type | What it is |
|---|---|
| **Funeral** | The deceased, date, cremation or burial, status, arranger, family contacts (added inline), in-house itinerary items (Paragraphs), photos, documents, family wishes, staff notes |
| **Contact** | Family member or other person. Tick *Main family contact* for the one who goes on the driver sheet |
| **Supplier** | Anyone Dixons book, including their own vehicles. *Type* drives the checks. Tick *Can only do one booking at a time* for a single hearse or a celebrant |
| **Booking** | One supplier for one funeral: when, status, quantity, pick-up and drop-off, supplier's reference, cost, disbursement flag, confirmation file. The title is generated |

**Pages**

- `/crm` – current funerals by date, with days to go and what's still outstanding
- `/crm/chase` – requested and provisional bookings still to confirm
- `/crm/suppliers` – supplier list
- On a funeral: print buttons, days to go, a *Still to do* box and the bookings table
- On a supplier: their upcoming bookings
- `/crm/funeral/NID/itinerary` – office itinerary PDF (timeline, contacts, who's booked, family wishes; no costs)
- `/crm/funeral/NID/driver-sheet` – vehicles and places only, plus the main contact

**"Still to do" checks** (in `src/CaseInfo.php`):

- no funeral date
- no family contact
- no officiant
- no hearse, horse and carriage or motorcycle hearse
- no crematorium for a cremation, or no cemetery for a burial
- any booking not yet confirmed

**Privacy.** CRM content needs the *Use the Dixons CRM* permission. The module
denies it to everyone else, including in listings and Views. Anonymous
visitors to `/` and `/crm` are sent to the login form, and the front page is
`/crm`.

## Changing things

- **Supplier types**: edit the allowed values on the Supplier *Type* field. Don't
  change existing keys: `src/SupplierTypes.php` uses them to group officiants,
  hearses and vehicles.
- **Layout of the funeral page**: use *Manage display*. The CRM boxes are extra
  fields, so you can move or hide them there.
- **PDF layout**: copy `templates/dixons-crm-print.html.twig` into your theme.
  Dompdf handles CSS 2.1, so stick to tables and simple blocks.
- **Dashboard**: plain controllers, so it works straight away. You can rebuild
  any of these pages as a View later.

## Not done yet

- Webform intake (first call, or families sending details and photos in) that
  creates or updates a Funeral
- Calendar view of the week
- Field groups or tabs on the long Funeral form
- Invoicing from costs and disbursements
- For live: HTTPS, a subdomain, two-factor login (TFA module), encrypted
  off-site backups of the database and `private/`, and an agreed retention
  period for closed cases (UK GDPR)
