<div align="center">
  <h1>Open Intranet <br> Workplace Hub</h1>
  <a href="https://www.gnu.org/licenses/old-licenses/gpl-2.0.html">
    <img alt="License" src="https://img.shields.io/badge/license-GPLv2%2B-blue.svg" />
  </a>
  <a href="https://git.drupalcode.org/project/openintranet">
    <img alt="Contributions welcome" src="https://img.shields.io/badge/contributions-welcome-brightgreen.svg" />
  </a>
  <a href="https://www.drupal.org/project/openintranet/issues">
    <img alt="Issue queue" src="https://img.shields.io/badge/issues-drupal.org-blue.svg" />
  </a>
  <p>
    <a href="https://www.drupal.org/project/openintranet">Project page</a> |
    <a href="https://git.drupalcode.org/project/openintranet">Repository</a> |
    <a href="https://www.drupal.org/project/openintranet/releases">Release notes</a> |
    <a href="https://www.droptica.com/products/intranet/">Request demo</a>
  </p>
</div>

# What is Open Intranet?

Open Intranet is a workplace hub that brings together news, knowledge, documents, people, and data from your existing systems—with full data ownership and unlimited customization. Built on PHP, modern Drupal and Symfony components.

## Why Choose Open Intranet?

- **One trusted hub**: Replace multiple fragmented intranets/internal systems with a single source of truth
- **Targeted updates**: Right message to the right people—no more email flooding
- **Deskless-friendly**: Mobile-first communication for frontline and field workers
- **Full control**: Data, security, and deployment options including on-prem
- **Customizable branding**: Full control over look and feel to match your company's visual identity
- **Custom integrations**: Connect with your existing systems (ERP, CRM, HR, legacy tools) without limitations
- **Custom features**: Build functionality that off-the-shelf solutions like SharePoint cannot provide
- **Long-term investment**: Open source foundation you can rely on for 5+ years without vendor lock-in
- **Enterprise-grade security**: Built on Drupal—trusted by governments, banks, and public institutions worldwide
- **Audit trail**: Track user actions and content changes for compliance and accountability

## Ready-to-go intranet features

- **News & Announcements**: Share company updates with access control per department or team
- **Events Calendar**: Schedule and manage company events
- **Knowledge Base**: Create and organize internal documentation
- **Document Management**: Store and share company documents
- **Employee Directory**: Searchable listing of staff with profiles
- **Internal Forms**: Custom forms for employee requests and feedback
- **Social Interactions**: Comments, reactions, and peer recognition (kudos)
- **User Management**: Integration with LDAP/SSO and role-based access control
- **Adoption Analytics**: Track engagement with RFV scoring, active users, and segment health
- **AI-Assisted Content**: AI helps create and improve news, articles, and announcements
- **AI-Powered Search**: Find information fast with RAG-powered vector search
- **Multi-Channel Notifications**: Reach users and external contacts via email and SMS
- **Responsive Design**: Works across desktop and mobile devices

## Who is this for?

- **Small and mid-sized companies (50–100 employees)**: Use Open Intranet as a ready-to-go platform with minimal setup
- **Large enterprises (1,000+ employees)**: We've delivered highly customized implementations for organizations with 7,000+ users

Whether you need a quick rollout or a tailored enterprise solution, Open Intranet scales with your organization.

## Pricing

Open Intranet is **free and open source**. Download, install, and use it at no cost.

For organizations that need professional support, [Droptica](https://www.droptica.com) offers paid services:

- **Implementation**: Full deployment and configuration for your organization
- **Customization**: Custom features, integrations, and branding
- **Data migration**: Move content from SharePoint, legacy intranets, or other systems
- **Training**: Workshops for administrators, editors, and end users
- **Security audits**: Penetration testing and compliance reviews (GDPR, ISO 27001)
- **Managed services**: Hosting, SLA, 24/7 support, and ongoing development—tailored to your needs
- **Mobile app**: Native iOS/Android app available as an optional add-on

[Contact Droptica](https://www.droptica.com/contact/) for a custom quote.

## What our clients say

> "Working with the Droptica team in creating our renewed intranet was great. We appreciated their flexibility, professionalism and efficient way of working. In case any changes were needed during the development they responded quickly. Within a very short time-frame our new intranet was created with a nice fresh look and feel. We can truly say that everybody is very enthusiastic about wAVe our new intranet platform."
>
> — **Nynke de Bakker**, Communications Manager, [Anthony Veder](https://www.droptica.com/case-study/modern-corporate-intranet-anthony-veder/)

## Demo

Want to see Open Intranet in action? [Request a demo](https://www.droptica.com/products/intranet/)—a Droptica specialist will walk you through the system. After the presentation, you'll receive a dedicated demo instance for 14 days to explore on your own.

You can also watch a [2-minute video demo on YouTube](https://www.youtube.com/watch?v=7PRuKjPJ9qs).

## Or install it yourself

**Step 1**: Install [DDEV](https://ddev.com).

**Step 2**: Clone the repository:

```
git clone https://git.drupalcode.org/project/openintranet.git openintranet
cd openintranet
```

**Step 3**: Run the launch script:

```
./launch-intranet.sh
```

**Step 4**: Complete the installation:

- Browser: `ddev launch`
- CLI: `ddev drush site-install openintranet --site-name="Open Intranet"`

## Themes

Two front-end themes are installed, both copied from `starter-theme/`:

- **`openintranet_theme`** (Bootstrap Barrio): the default theme.
- **`openintranet_mercury`** (Mercury based: Tailwind CSS v4, single-directory
  components): the new skin, installed next to it by the recipe
  `recipes/openintranet_mercury` during site install. On an existing site
  run `ddev drush theme:install openintranet_mercury` while openintranet_theme
  is still the default theme: it copies the block placements. Applying the
  recipe there installs the theme without any blocks (a recipe installs
  themes while config is syncing, and the block module skips the copy).
  Work in progress.

Switch the default theme in *Appearance* (`/admin/appearance`) or with
`ddev drush config:set system.theme default openintranet_mercury`. The user
profile pages are themed by the `theme_switcher` rule "User edit": point its
theme and admin theme at the same theme
(`/admin/config/system/theme_switcher/edit/user_edit`). Front-end
builds: `ddev theme` (openintranet_theme) and `ddev theme mercury build|watch`
(see `starter-theme/openintranet_mercury/OPENINTRANET.md`).

**Canvas** (visual page builder, proof of concept) is installed by the
installer as its last step (`recipes/openintranet_canvas`). Known issue:
Canvas 1.13 rejects private file uploads, see its `README.txt`.

## Open Intranet is a starter — you own the code

Open Intranet gives you a complete, working intranet as a **starting
point**. During installation its custom modules and theme are copied into
your project (`web/modules/openintranet_custom_modules/`,
`web/themes/custom/`) and from that moment they are **your code**:

- **Updated by you via Composer**: Drupal core and all contributed modules —
  they carry the vast majority of the security surface and keep receiving
  updates the normal way.
- **Owned by you, frozen at install**: the Open Intranet modules and theme.
  Change them freely — there is **no upgrade path** and new Open Intranet
  releases apply to new installations only. Every copied module and theme is
  stamped with its source version (`starter_source` in the info.yml), so you
  can always diff your code against the release it came from.
- **Security notices**: if a security issue is found in the starter code, an
  advisory with a patch against each affected release will be published on
  the project page — apply it to your copy.
- Put your own modules in `web/modules/custom/` — it stays untouched, so
  your code and the starter code never mix.

This model is deliberate: after years of maintaining distributions we know
an upgrade promise across heavily customized sites cannot be kept honestly.
A starter contract can.

## Prerequisites

- [DDEV](https://ddev.com)
- [Docker](https://www.docker.com) (required by DDEV)
- [Git](https://git-scm.com)

## FAQ

**Is it really free?**
Yes. Open Intranet is released under GPL v2+. You can download, install, modify, and use it without paying anything. Droptica offers optional paid services for organizations that need professional support.

**Can I connect the intranet with our existing tools?**
Absolutely. Open Intranet can integrate with Active Directory, LDAP, and SAML/OpenID Connect for SSO. It also works with Google Workspace, Microsoft 365 for calendars and documents, and with HR/ERP/CRM platforms via API.

**Will employees require training?**
Most likely not. Open Intranet has a user-friendly layout, similar to modern web platforms. Employees can get started and navigate the system with minimal guidance.

**How does AI work in Open Intranet?**
Open Intranet includes AI-assisted content creation (suggesting text for news, articles, and announcements) and AI-powered search using RAG (Retrieval-Augmented Generation) with vector search to help employees find information fast.

**Can I deploy it on-premises?**
Yes. Open Intranet runs on standard PHP infrastructure. You can deploy it on your own servers, in a private cloud, or use any hosting provider that supports PHP and MySQL/PostgreSQL.

# Resources

#### Learn more about Open Intranet

- [Project page](https://www.drupal.org/project/openintranet)
- [Release notes](https://www.drupal.org/project/openintranet/releases)
- [Issue queue](https://www.drupal.org/project/openintranet/issues)
- [Git repository](https://git.drupalcode.org/project/openintranet)
- [Video demo](https://www.youtube.com/watch?v=7PRuKjPJ9qs)

#### License

- [GNU GPL v2 or later](https://www.gnu.org/licenses/old-licenses/gpl-2.0.html)

---

## About Droptica

**Built with ❤️ by [Droptica](https://www.droptica.com) 🇵🇱**

Solid Open Source solutions for ambitious companies.

**What we do:**

- **Create:** Open Intranet, Droopler CMS, Campus CMS, Druscan
- **AI Development:** AI chatbots (RAG), autonomous agents, OpenAI/Claude integrations, custom AI models, CMS content automation & translation, workflow automation
- **Customize:** Drupal, Mautic, Sylius, Symfony
- **Support & maintain:** Security, updates, training, monitoring 24/7

**Trusted by:** Corporations • SMEs • Startups • Universities • Government
