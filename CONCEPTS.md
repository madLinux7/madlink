# Concepts

Shared domain vocabulary for this project — entities, named processes, and status concepts with project-specific meaning. Seeded with core domain vocabulary, then accretes as ce-compound and ce-compound-refresh process learnings; direct edits are fine. Glossary only, not a spec or catch-all.

## Themes

### Theme package

A theme package is the installable presentation code and metadata that define how a madlink public page renders, identified by a stable slug and a positive integer theme version.

It declares its supported theme contract and earliest compatible madlink release; the slug alone determines the theme prefix.

### Theme catalog

The theme catalog is the published set of official and community theme versions, each binding a theme package's slug and integer `theme_version` to a repository and exact source commit.

Published version assignments are immutable, including after removal from the catalog; the highest listed integer is the current version for that theme.

### Core theme

A core theme is a theme package that madlink requires to be installed, with its slug and source repository reserved by the application.

Startup restores missing core themes, leaves valid installed packages unchanged, and preserves invalid packages while reporting failure.

### Official

Official is the origin classification for an intact package from the official theme catalog, or a core theme declaring its designated repository.

Official origin does not establish that installed files match a catalog commit; that is the separate Verified status.

### Verified

Verified means an installed theme package's complete file inventory matches the exact commit assigned to its repository, slug, and `theme_version` in the instance's last successfully checked theme catalog.

An older version can remain Verified while listed. Removing its catalog entry removes Verified without deleting the installed package, and changing page design settings does not change package verification. Verification can be historical when the catalog has not been refreshed successfully or recently.

## Page access

### Page access grant

A page access grant gives one employee of an account a separate access level (none, read or write) for each area of one page: profile, design, links, support, analytics and media.

A grant also says whether the employee may change the page's address. Account owners and superadmins need no grant. Read allows viewing an area; write also allows changing it. Media write lets an employee upload and delete media library files and place them in the page's media slots; viewing the library needs only media read.

### API token

An API token is a credential a user creates so that an AI assistant or a script can act for them, with a lifetime and permissions of its own. A dashboard sign-in is a session, not an API token.

Its global and page permissions are each either mirrored, so they follow the owner's current rights, or adjusted, so they are a fixed selection within those rights. It never allows more than its owner may do. Deleting pages, managing employees and managing the instance need an extra tick even on a mirrored token.

### Disabled account

A disabled account owner cannot sign in, and neither can the employees of that account.

The employees' own status stays unchanged, so enabling the owner again restores the previous state. Published pages stay public.

### Media slot

A media slot is one position on a page where a media library file is displayed: the profile image, the background, the share image, or the thumbnail of one link.

Assigning, replacing or removing the file in a slot requires media write on that page, whichever part of the page the request otherwise edits. The one exception: a profile writer may remove the share image, because the search settings remove it as part of the profile text. Each filled slot is recorded as a usage of its media file; a theme that uses the profile image as background records that as a further usage of the same file, not as a slot of its own.

## Legal texts

### Instance-wide legal text

An instance-wide legal text is the imprint or privacy policy the instance itself publishes at `/imprint` and `/data-privacy`, as opposed to the legal texts of a page.

It is a document from the shared legal text catalog that a superadmin, or an account holding the instance-wide legals permission, assigns to the instance; each of the two types has at most one. The sign-in pages and "About & licenses" link it. A generated privacy policy used this way describes the account and dashboard instead of the page statistics, while the same document on a page keeps its page wording. Nobody can delete an assigned document, and only those who may assign it can change it. Without an assignment the address answers 404 and no link appears.

## Deployment

### Proxy mode

The proxy mode says who terminates HTTPS in front of a self-hosted madlink: in standalone mode a Caddy container started with madlink owns the public web ports and obtains certificates itself; in host Nginx mode a web server already running on the host forwards requests to madlink's local port.

Standalone mode suits a server that runs nothing else on the public web ports; host Nginx mode is for a server where another proxy already holds them. Both run the same madlink image, and the operator switches between them through the instance's environment file, not through a different set of files.

### Image variant

An image variant is one of the two published madlink container images: the standard image, or the scraper variant, which also bundles a headless browser so the dashboard can import links from other link-in-bio services.

Only the scraper variant contains the browser link import needs, and it turns link import on by default; the standard image cannot offer it. An operator picks the variant when installing and can switch it on a later upgrade. Building from a clone of the repository produces either variant locally.
