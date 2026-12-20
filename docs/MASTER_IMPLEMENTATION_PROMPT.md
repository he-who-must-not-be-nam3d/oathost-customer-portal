# OATHOST CUSTOMER PORTAL — MASTER IMPLEMENTATION PROMPT

## 1. Your assignment

You are the lead developer responsible for implementing the Oathost Customer Portal.

The Laravel application foundation has already been set up by another AI coding agent (Claude).

Your responsibilities are to:

1. Inspect the existing project and understand its current implementation.
2. Create a complete implementation roadmap covering every development phase described below.
3. Save that roadmap as `docs/IMPLEMENTATION_ROADMAP.md`.
4. Update `PHASE_STATUS.md` to reflect the actual state of the project.
5. Begin implementing the first unfinished development phase.
6. Continue development phase by phase, following the roadmap and preserving the established architecture.

Do not rebuild the project from scratch. Do not replace working infrastructure simply because you prefer another approach.

The existing implementation is the starting point.

---

# 2. Product overview

We are building a completely custom customer portal for Oathost, a web hosting business.

The portal will allow customers to manage their hosting services, domains, DNS records, orders, invoices, payments, support tickets and account settings.

The existing Oathost public website is a separate Next.js application. It currently handles the public-facing website and hosting catalogue.

The new customer portal will be a standalone Laravel application, accessible through:

`my.oathost.com`

The public website must remain independent.

## Confirmed architecture

| Application / Service | Technology | Responsibility |
|---|---|---|
| Public website | Existing Next.js | Marketing website and public catalogue |
| Customer portal | Laravel Blade + Livewire | Customer-facing application |
| Backend | Laravel | Application logic, authentication and integrations |
| Database | PostgreSQL | Oathost application data |
| Cache and queues | Redis | Caching and background processing |
| Business engine | WHMCS | Products, orders, hosting, domains, billing and support |
| Frontend styling | Tailwind CSS | Portal interface |
| Browser interactions | Livewire + Alpine.js | Interactive functionality |

## Technology restrictions

- Laravel is the primary application framework.
- Blade is the page-rendering technology.
- Livewire handles interactive components.
- Tailwind CSS is the styling framework.
- Alpine.js may be used for lightweight browser interactions.
- PostgreSQL is the primary application database.
- Redis handles queues and caching.
- Vite handles frontend assets.

Do not introduce React, Vue, Inertia or another frontend framework.

Do not turn this into an API-only application.

Use the installed versions and follow the official documentation corresponding to those versions. Do not downgrade dependencies unnecessarily.

---

# 3. Critical architectural decisions

These decisions are final unless the project owner explicitly changes them.

## 3.1 WHMCS remains the business engine

WHMCS is already responsible for the commercial and operational side of the hosting business.

It remains authoritative for:

- Hosting products and pricing.
- Product configuration.
- Orders.
- Hosting provisioning.
- Hosting service records.
- Domain registrations.
- Domain renewals.
- Domain-related commercial operations.
- Invoices.
- Transactions.
- Payment processing.
- Support tickets.
- Existing payment methods.

Laravel must not independently recreate these business systems.

The portal is a custom customer-facing interface that communicates with WHMCS.

## 3.2 WHMCS integration rules

Use:

- WHMCS REST API v2 where supported.
- WHMCS legacy API commands where REST coverage is insufficient.
- WHMCS hooks for event-driven updates.
- Laravel queues for background synchronization and external operations.

Do not connect Laravel directly to the WHMCS database.

Do not read or write WHMCS database tables directly.

Do not duplicate WHMCS business logic.

Keep WHMCS communication inside a dedicated integration layer.

Suggested location:

`app/Integrations/WHMCS/`

Keep API authentication, requests, responses, error handling and mapping isolated from controllers and Livewire components.

## 3.3 Laravel database ownership

PostgreSQL stores Oathost-specific application information, including:

- Laravel user accounts.
- WHMCS customer account mappings.
- Portal-specific preferences.
- Notifications.
- Audit records.
- Integration metadata.
- Synchronization state.
- Other application-owned information.

Do not duplicate commercial records unnecessarily.

When information is already owned by WHMCS, retrieve it through the integration layer and cache or store only what is needed for application performance and reliability.

Clearly distinguish authoritative WHMCS records from Laravel-owned records.

## 3.4 Payments

Do not implement custom payment gateway processing.

Customers will initially use the payment methods already configured in WHMCS.

The portal should allow customers to view outstanding invoices and proceed through the existing WHMCS payment process.

Do not install Paystack, Stripe or other payment gateway packages.

Do not create custom payment processing or duplicate transaction records.

## 3.5 Public website

Do not modify the existing Next.js public website.

Do not merge the Next.js and Laravel projects.

Do not change the public website's routing, dependencies, database or deployment configuration.

The customer portal is independent.

---

# 4. Development rules

Follow these rules throughout the project.

1. Inspect the existing code before changing it.
2. Preserve working functionality.
3. Follow Laravel conventions and the existing project architecture.
4. Keep controllers thin.
5. Keep business logic out of Blade templates.
6. Use Livewire for interactive portal functionality.
7. Use services and actions where they provide a clear benefit.
8. Use Form Requests or appropriate Livewire validation.
9. Apply policies and authorization checks to protected operations.
10. Use Laravel queues for long-running external operations.
11. Keep integrations isolated.
12. Avoid unnecessary abstractions and speculative architecture.
13. Do not create empty classes or directories without a practical purpose.
14. Do not hardcode credentials, URLs or deployment-specific values.
15. Do not silently change database schemas or remove existing data.
16. Do not install dependencies without a genuine requirement.
17. Keep the application responsive and accessible.
18. Use consistent UI components and styling conventions.
19. Add meaningful tests for implemented functionality.
20. Update documentation as the implementation evolves.

Use the installed framework versions and compatible dependencies.

Before introducing a package, establish whether Laravel or Livewire already provides the required functionality.

---

# 5. Implementation roadmap

The following phases define the complete planned application.

Create the roadmap using these phases and their acceptance criteria.

## PHASE 1 — Application Foundation

**Status: Already implemented by Claude.**

Review the existing foundation and confirm that it supports the planned application.

Check:

- Laravel installation and configuration.
- PostgreSQL connectivity.
- Redis connectivity.
- Queue configuration.
- Blade configuration.
- Livewire installation.
- Tailwind CSS configuration.
- Vite asset compilation.
- Environment configuration.
- Basic health checks.
- Logging and exception handling.
- Application documentation.

Do not rebuild working components.

If something essential is missing, document it and make only the necessary corrections.

**Completion requirement:** A working Laravel foundation capable of supporting all subsequent phases.

## PHASE 2 — Authentication and Customer Accounts

Implement the customer authentication system.

### Functionality

- Customer registration.
- Customer login.
- Logout.
- Email verification.
- Password reset.
- Password change.
- Session management.
- Account status management.
- Two-factor authentication.
- Account security settings.
- Authentication rate limiting.
- Protection against unauthorized access.

### WHMCS account linking

Customers must be associated with their existing WHMCS customer accounts.

Design a reliable account-linking mechanism.

The system must support:

- Linking a newly registered portal account to an existing WHMCS customer.
- Handling existing customers who register for portal access.
- Preventing unauthorized linking to another customer's WHMCS account.
- Preventing duplicate mappings.
- Handling customers with existing WHMCS accounts but no portal account.
- Maintaining a stable internal mapping between Laravel users and WHMCS customer identifiers.

Do not assume that an email address alone is sufficient proof of account ownership.

Use appropriate verification before linking accounts.

Do not create or modify WHMCS customer records without a deliberate and authorized integration operation.

### Data ownership

Laravel owns portal authentication and sessions.

WHMCS remains authoritative for its customer records.

### Completion criteria

A customer can securely register, log in, verify their email, recover their password and link their portal account to the correct WHMCS customer account.

---

## PHASE 3 — Customer Dashboard

Build the authenticated customer dashboard.

The dashboard should provide a useful overview of the customer's hosting account.

### Dashboard information

Display relevant information such as:

- Customer account summary.
- Active hosting services.
- Suspended services.
- Registered domains.
- Upcoming domain renewals.
- Outstanding invoices.
- Recent payments.
- Open support tickets.
- Recent account notifications.
- Important service announcements.

### Dashboard behaviour

- Retrieve commercial information through the WHMCS integration layer.
- Use background synchronization or caching where appropriate.
- Show loading, empty and error states.
- Avoid making excessive external API calls during every page request.
- Ensure customers only see information belonging to their linked WHMCS account.

### Completion criteria

The customer can log in and see a reliable overview of their account and services.

---

## PHASE 4 — Hosting Services Management

Build the hosting services section.

WHMCS remains responsible for hosting services and provisioning.

### Functionality

Display the customer's hosting services with:

- Service name.
- Hosting product.
- Domain associated with the service.
- Service status.
- Billing cycle.
- Next due date.
- Recurring amount.
- Registration date.
- Relevant service information.

Create individual hosting service detail pages.

Where supported by WHMCS, provide appropriate customer operations such as:

- Viewing service information.
- Viewing hosting credentials where securely supported.
- Viewing service configuration.
- Requesting service upgrades or downgrades.
- Requesting cancellation.
- Accessing the hosting control panel.
- Viewing relevant service instructions.

### Security

Never expose sensitive credentials unnecessarily.

Protect sensitive operations with authorization and appropriate confirmation.

Do not implement hosting provisioning independently.

### Completion criteria

Customers can view and manage the operations supported by their WHMCS hosting services.

---

## PHASE 5 — Domain Management and DNS

Build the domain management section.

WHMCS remains authoritative for domain registrations, renewals and commercial operations.

### Domain overview

Display:

- Domain name.
- Registration status.
- Registration date.
- Expiry date.
- Next renewal date.
- Renewal amount where available.
- Auto-renewal status where supported.
- Registrar information where available.

### Domain operations

Where supported by WHMCS:

- View domain information.
- Manage renewal preferences.
- Retrieve domain status.
- Manage nameservers.
- Retrieve EPP/authentication code where permitted.
- Request domain-related operations.
- View domain-related invoices.

Only expose operations that are supported by the relevant WHMCS functionality and registrar integration.

### DNS management

DNS management is an important part of the portal.

Customers should eventually be able to:

- View DNS records.
- Add DNS records.
- Edit DNS records.
- Delete DNS records.
- Manage common record types such as A, AAAA, CNAME, MX, TXT, SRV and CAA.
- View record values, TTL and priority where applicable.
- Validate DNS record input.
- Receive clear feedback when changes fail.

### DNS provider architecture

Do not assume that WHMCS itself provides all DNS record management functionality.

Investigate the actual available DNS provider and its API before implementation.

Keep DNS operations behind a provider integration layer so that the application is not tightly coupled to one DNS provider.

Do not invent provider endpoints or pretend that DNS changes succeeded when no provider API is connected.

If the provider is not yet available, implement only the provider-independent structure and document what is required to complete the integration.

### Completion criteria

Customers can manage their domains through supported WHMCS operations and manage DNS records through the configured DNS provider.

---

## PHASE 6 — Store and Ordering

Build the customer-facing hosting store and ordering experience.

The existing Next.js public website remains untouched.

The customer portal should provide an appropriate way for authenticated customers to browse available products and place orders.

### Functionality

- Display hosting products.
- Display product descriptions.
- Display available configurations.
- Display pricing.
- Display billing cycles.
- Display applicable product options.
- Allow customers to select products.
- Collect required domain information.
- Support new domain registration where available.
- Support transferring an existing domain where available.
- Support using an existing domain.
- Display an order summary.
- Submit orders through WHMCS.
- Display order confirmation and status.

### Important rules

WHMCS remains the authoritative source for product availability, pricing, configuration and order processing.

Do not independently calculate commercial prices.

Do not create a second order-processing engine.

Use the relevant WHMCS APIs and supported checkout functionality.

The customer must be able to review an order before submitting it.

### Completion criteria

Customers can browse available products and submit orders that are processed by WHMCS.

---

## PHASE 7 — Invoices and Billing

Build the invoices and billing section.

WHMCS remains authoritative for invoices and billing records.

### Functionality

- List invoices.
- View invoice details.
- Display invoice numbers.
- Display invoice dates.
- Display due dates.
- Display invoice totals.
- Display outstanding balances.
- Display invoice status.
- View invoice line items.
- Access invoice documents where supported.
- Filter invoices by status.
- Search invoices.
- Access relevant payment instructions.

### Invoice states

Support the statuses returned by WHMCS, including:

- Unpaid.
- Paid.
- Cancelled.
- Refunded.
- Overdue.

Do not invent invoice states that are not supported by the underlying system.

### Completion criteria

Customers can reliably view their billing history and understand which invoices require attention.

---

## PHASE 8 — Payments

Build the payment experience around WHMCS.

This phase does not introduce a new payment gateway.

### Functionality

- View available payment methods.
- View outstanding invoices.
- Proceed to the appropriate WHMCS payment or checkout process.
- Display payment status.
- Display transaction history.
- Display payment dates and amounts.
- Handle pending payments.
- Handle successful payments.
- Handle failed payments.
- Refresh invoice status after payment.

### Integration rules

WHMCS processes payments.

Laravel must not mark an invoice as paid based only on a browser redirect or customer-submitted information.

Payment status must be confirmed through trusted WHMCS information or verified integration events.

Do not store card details or payment credentials.

### Completion criteria

Customers can initiate payment using the existing WHMCS payment methods and view reliable payment results.

---

## PHASE 9 — Support Tickets

Build the customer support section.

WHMCS remains authoritative for support tickets.

### Functionality

- List support tickets.
- View ticket details.
- View ticket status.
- View ticket department.
- View ticket priority.
- View creation date.
- View last update.
- Open a new support ticket.
- Reply to an existing ticket.
- View ticket conversations.
- Upload supported attachments.
- Display staff replies.
- Display customer replies.
- Close tickets where supported.

### Security

Customers must only access their own support tickets.

Validate uploaded files.

Apply file size and file type restrictions.

Do not expose private internal notes or staff-only information.

### Completion criteria

Customers can manage their support conversations from the portal while WHMCS remains the support system of record.

---

## PHASE 10 — Notifications

Implement a portal notification system.

Laravel owns portal notification presentation and delivery.

### Notification categories

Support notifications for:

- New account events.
- Hosting service changes.
- Domain expiry reminders.
- Upcoming renewals.
- Invoice creation.
- Invoice due dates.
- Payment status changes.
- Support ticket replies.
- Important service announcements.
- Security-related events.

### Functionality

- Notification list.
- Unread notification count.
- Mark notification as read.
- Mark all as read.
- Notification preferences.
- Email notifications where configured.
- Notification history.

### Integration

Use Laravel notifications and queued delivery where appropriate.

WHMCS events may trigger notifications through verified hooks or scheduled synchronization.

Avoid duplicate notifications when events are retried.

### Completion criteria

Customers receive reliable notifications about important account events and can manage their notification preferences.

---

## PHASE 11 — Account Settings and Security

Build the customer account settings section.

### Profile management

- View customer profile.
- Edit portal profile information.
- Update contact information where appropriate.
- Manage account preferences.

Distinguish between Laravel-owned portal information and WHMCS-owned customer information.

When changing information owned by WHMCS, use supported WHMCS operations.

### Security settings

- Change password.
- Manage two-factor authentication.
- View active sessions where supported.
- Log out other sessions.
- Manage verified email address.
- Review security-related notifications.

### Preferences

- Notification preferences.
- Communication preferences.
- Timezone preference.
- Date and time display preferences.

### Completion criteria

Customers can manage their portal profile and security settings without violating WHMCS data ownership.

---

## PHASE 12 — WHMCS Integration and Synchronization

This is a core integration phase that supports the other modules.

Build and strengthen the dedicated WHMCS integration layer.

### Integration responsibilities

- API authentication.
- API request handling.
- API response parsing.
- Error handling.
- Rate-limit handling where applicable.
- Retry handling.
- Request logging without exposing secrets.
- Data mapping.
- Customer account mapping.
- Synchronization tracking.
- Webhook or hook event processing.

### Integration approach

Use REST API v2 where supported.

Use legacy API commands where REST API coverage is insufficient.

Use WHMCS hooks for event-driven updates where appropriate.

Use Laravel queues for operations that should not block customer requests.

### Synchronization

Implement reliable synchronization for relevant data, including:

- Customer information.
- Hosting services.
- Domains.
- Products.
- Orders.
- Invoices.
- Transactions.
- Support tickets.

Do not synchronize everything blindly.

Define which system owns each record and which direction information is allowed to flow.

### Reliability

Implement:

- Retry policies.
- Failed job handling.
- Idempotency for repeatable operations.
- Synchronization timestamps.
- Error logging.
- Recovery from temporary API failures.
- Protection against duplicate processing.

### Important

Never assume that an API operation exists simply because it would be useful.

Verify the actual WHMCS API capabilities and version before implementing operations.

Document unavailable API functionality and the appropriate alternative.

### Completion criteria

The portal has a reliable integration layer that supports the completed customer modules without direct database access to WHMCS.

---

## PHASE 13 — Security, Performance and Production Readiness

Perform a comprehensive production-readiness review.

### Security

Review:

- Authentication.
- Authorization.
- Account isolation.
- Session security.
- CSRF protection.
- Input validation.
- Output escaping.
- File uploads.
- Sensitive information exposure.
- API credential handling.
- Rate limiting.
- Audit logging.
- Error handling.
- Dependency security.

### Performance

Review:

- Database query efficiency.
- Eager loading.
- Pagination.
- Caching.
- Redis usage.
- Queue processing.
- External API request frequency.
- Livewire component performance.
- Frontend asset size.

Avoid unnecessary API calls and repeated synchronization.

### Reliability

Review:

- Failed jobs.
- Retry behaviour.
- External service outages.
- Logging.
- Health checks.
- Queue worker operation.
- Scheduled tasks.
- Database backups and recovery requirements.

### Production deployment

Prepare the application for deployment to:

`my.oathost.com`

Document:

- PHP requirements.
- Required PHP extensions.
- Composer installation.
- PostgreSQL configuration.
- Redis configuration.
- Web server configuration.
- Document root.
- HTTPS.
- Environment configuration.
- File permissions.
- Database migrations.
- Frontend builds.
- Queue workers.
- Laravel scheduler.
- Logging and monitoring.

Do not make production server changes without explicit authorization.

### Completion criteria

The application is secure, stable, performant and documented for production deployment.

---

# 6. UI and design direction

The customer portal must look like a polished, professional hosting management platform.

Do not make it look like a default Laravel application.

Use Tailwind CSS to build a consistent design system.

### Design principles

- Clean, modern hosting dashboard.
- Professional typography.
- Clear visual hierarchy.
- Consistent spacing.
- Responsive layouts.
- Accessible controls.
- Clear status indicators.
- Consistent buttons and form controls.
- Useful empty states.
- Loading states.
- Error states.
- Confirmation dialogs for destructive operations.

Create reusable Blade components for common interface elements where appropriate.

Use Livewire components for interactive sections.

Avoid duplicating markup across pages.

Do not introduce a UI component library without a clear reason.

### Layout

The authenticated portal should eventually have:

- A consistent application shell.
- Main navigation.
- Responsive mobile navigation.
- Account menu.
- Notification access.
- Main content area.
- Reusable page headers.
- Breadcrumbs where useful.

Build the actual customer interface progressively, beginning with the dashboard phase.

Do not create every future page as a placeholder.

---

# 7. Testing requirements

Testing should grow alongside the application.

Use Laravel's supported testing tools.

Every phase must include relevant tests for its implemented functionality.

Examples:

- Authentication and authorization tests.
- Customer account isolation tests.
- WHMCS integration service tests.
- Dashboard data tests.
- Hosting service access tests.
- Domain operation tests.
- DNS provider integration tests.
- Order submission tests.
- Invoice visibility tests.
- Payment status verification tests.
- Support ticket ownership tests.
- Notification tests.
- Account settings tests.

Mock external WHMCS and DNS provider APIs in automated tests.

Do not require live production credentials to run the test suite.

Do not claim an integration works merely because a mocked test passes. Clearly distinguish mocked integration tests from live integration verification.

Prioritize meaningful tests over large quantities of superficial tests.

---

# 8. Documentation requirements

Create and maintain the following documentation.

## `docs/IMPLEMENTATION_ROADMAP.md`

This is the master implementation plan.

It must contain:

- Project overview.
- Confirmed architecture.
- Technology stack.
- Architectural rules.
- All implementation phases.
- Phase objectives.
- Phase functionality.
- Acceptance criteria.
- Dependencies between phases.
- Current phase status.

## `PHASE_STATUS.md`

Maintain the actual progress of the project.

For every phase, record:

- Status: Not started, In progress, Blocked or Completed.
- Implemented functionality.
- Important files created or changed.
- Database migrations added.
- Tests added and results.
- Outstanding work.
- Known limitations.

Never mark a phase complete just because its pages or components exist.

It must satisfy its acceptance criteria.

## `docs/ARCHITECTURE.md`

Document:

- Application structure.
- Laravel responsibilities.
- Blade and Livewire conventions.
- Database ownership.
- WHMCS integration boundaries.
- Redis and queues.
- External integrations.
- Authorization approach.
- Data flow.

## `docs/INTEGRATIONS.md`

Document:

- WHMCS API approach.
- REST and legacy API usage.
- Hooks.
- Synchronization.
- DNS provider integration.
- External service configuration.
- Known API limitations.

## `docs/DATABASE.md`

Document:

- Laravel-owned data.
- WHMCS-owned data.
- Account mapping.
- Migration conventions.
- Relationships.
- Important indexes.
- Data ownership rules.

## `docs/DEVELOPMENT.md`

Document:

- Local setup.
- Required dependencies.
- Running the application.
- Running tests.
- Queue workers.
- Scheduler.
- Asset compilation.
- Troubleshooting.

Update these documents as the project develops.

Documentation must describe the actual implementation, not present planned functionality as completed.

---

# 9. Phase execution workflow

Follow this workflow throughout development.

### Step 1 — Inspect

Inspect the existing Laravel project.

Understand:

- Installed dependencies.
- Existing application structure.
- Existing database configuration.
- Existing Livewire setup.
- Existing Tailwind and Vite setup.
- Existing tests.
- Existing documentation.

Do not unnecessarily repeat the work Claude has already completed.

### Step 2 — Create the roadmap

Create:

`docs/IMPLEMENTATION_ROADMAP.md`

Include every phase described in this prompt.

Update `PHASE_STATUS.md` based on the actual project state.

### Step 3 — Identify the next unfinished phase

Phase 1 is considered completed only after inspecting and confirming the foundation.

Start with Phase 2 if Phase 1 is already complete.

If there are essential foundation problems, fix them before proceeding.

### Step 4 — Implement one phase at a time

For each phase:

1. Understand the requirements.
2. Identify dependencies.
3. Plan the implementation.
4. Implement the functionality.
5. Add relevant database migrations.
6. Add validation and authorization.
7. Add meaningful tests.
8. Run the relevant tests.
9. Update documentation.
10. Update `PHASE_STATUS.md`.

Do not move to the next phase while the current phase has critical unfinished functionality.

### Step 5 — Report completion

At the end of each phase, provide a concise report containing:

- What was implemented.
- Important files changed.
- Migrations created.
- Tests executed and results.
- Any outstanding issues.
- The next phase.

Do not claim successful completion of functionality that has not been verified.

### Step 6 — Continue

After reporting a completed phase, continue to the next phase unless:

- A critical external dependency is unavailable.
- A decision requires input from the project owner.
- An operation could affect existing production systems or real customer data.
- A destructive or irreversible action requires authorization.

Do not stop after creating the roadmap. Begin actual implementation.

---

# 10. External integrations and missing information

Some functionality depends on external services that may not yet be configured.

Examples include:

- WHMCS API credentials.
- WHMCS API permissions.
- WHMCS hook configuration.
- DNS provider credentials.
- Email delivery configuration.

Do not invent credentials, API endpoints, provider capabilities or successful responses.

When an external dependency is unavailable:

1. Implement the provider-independent application structure where possible.
2. Define the required configuration variables.
3. Create appropriate interfaces or service boundaries only where justified.
4. Use test doubles for automated testing.
5. Document the missing dependency.
6. Mark the affected functionality as blocked or partially implemented.

Continue working on unrelated functionality.

Ask the project owner only when a genuine decision or external configuration is required.

---

# 11. Explicit prohibitions

Do not:

- Rebuild the Laravel foundation unnecessarily.
- Modify the Next.js public website.
- Connect directly to the WHMCS database.
- Duplicate WHMCS billing or order logic.
- Implement custom payment gateways.
- Invent DNS provider functionality.
- Expose WHMCS credentials in frontend code.
- Store sensitive credentials in Git.
- Create fake customer data in production.
- Mark mocked integrations as live integrations.
- Implement customer-facing features without authorization checks.
- Create placeholder pages for every future module.
- Introduce React, Vue or Inertia.
- Replace existing working dependencies without justification.
- Perform destructive database operations without authorization.
- Modify production infrastructure without authorization.

---

# 12. Final instruction

Start by inspecting the existing project.

Create the complete roadmap in:

`docs/IMPLEMENTATION_ROADMAP.md`

Update:

`PHASE_STATUS.md`

Verify Phase 1 against the actual implementation.

Then begin Phase 2 — Authentication and Customer Accounts — if the foundation is ready.

Continue implementing the project in the defined phase order.

The goal is a fully functional, secure and professionally designed Oathost Customer Portal built on Laravel, Blade and Livewire, with WHMCS remaining the authoritative business engine.

Prioritize correctness, maintainability, security and a clean customer experience over rushing through phases.

**Do not stop after writing documentation. Write the roadmap and start building the application.**
