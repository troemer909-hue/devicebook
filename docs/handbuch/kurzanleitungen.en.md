# DeviceBook – Quick guides by role

These quick guides describe the main workflows. Terms follow the glossary. Entered content stays in the language it was written in; AI translation happens only on request and only if your tenant has enabled it.

## Signing in and security

- Sign in with e-mail and password. On first use, set up the second factor: scan the QR code with an authenticator app, enter the code and keep the recovery codes safe.
- Set the interface language (German, English, Russian, Turkish) and light/dark mode in the top bar.
- If you suspect misuse: sign out under "Profile", change your password and inform your administrator.

## Tenant administrator (service organization)

- Create customers: **Customers → Create customer**. Invite users and set roles and assigned customers: **Users**.
- Maintain device types, models and checklists: **Device catalog**. Only released versions are used for maintenance and inspection.
- Create sites, rooms and devices, or take them over by import (**Devices → Import**: dry run first, check the error report, then import).
- Hand a device over to another customer: device file → **Handover**. The new customer sees only the released history; the QR code is reissued.
- Settings: notifications, AI translation (on/off), license. Changes appear in the **Log**.
- End of a customer contract: start the wind-down period (read and export only); after it has expired and with no open items, erase with name confirmation (currently only via the API or operations, no user interface yet).

## Service lead

- **Service requests**: review new requests, assign technician and appointment, change status only in permitted steps, document the work and complete.
- **Maintenance**: calendar of due and overdue tasks; a scheduled appointment does not extend the deadline.
- **Warranties**: terms, extensions, warranty claims; notices before expiry.
- **Reports**: evaluations and exports (devices, deadlines, service).

## Technician

- Find a device: **QR scan** (camera) or search in **Devices**. Without permission no device data is shown.
- Perform maintenance or inspection: open the task, work through the checklist, enter measurements, complete; the report can be output as PDF. Completed reports are never overwritten, only replaced by a new version.
- Process a service request: messages, documents, work log; record material and time.
- On mobile you can add the app to the home screen.

## Customer administrator and customer user

- You only see the data of your own organization. Internal notes and documents of the service organization are invisible to you.
- **Portal**: overview of devices, due deadlines and open requests.
- Create a **service request**: choose the device, describe the problem, attach documents or photos; follow progress through to the completion report.
- View the device file, maintenance and inspection history and warranties; export data.

## External inspector (time-limited access)

- Your access is time-limited and ends at the expiry date or immediately on revocation.
- You see the sites, devices, maintenance and documents released to you (read only).

## Help

- Forgot password: choose "Forgot password" on the sign-in page.
- Lost second factor: use a recovery code or ask your administrator to reset it.
- A page shows "No access": you lack the permission; contact your administrator.
