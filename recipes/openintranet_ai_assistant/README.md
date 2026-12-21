# [Open Intranet] AI Assistant

The recipe adds a chat in the bottom-right corner that answers questions from the intranet: pages, news, events, Knowledge Base articles, colleagues, documents and menu links. It reads only what the person asking may already open on the site, and it cannot change anything.

## Recipes

| Recipe | What it does |
|---|---|
| `openintranet_ai_assistant` | Installs the assistant and places the chat block in the `openintranet_theme` content region. Under another theme, place the block by hand. Asks which roles get the chat. Uses the site's default AI chat provider. |
| `openintranet_ai_assistant_openai` | Base recipe + OpenAI. Default model `gpt-5.6-terra`, key from `OPENAI_API_KEY`. |
| `openintranet_ai_assistant_anthropic` | Base recipe + Anthropic. Default model `claude-sonnet-5-5`, key from `ANTHROPIC_API_KEY`. |
| `openintranet_ai_assistant_amazeeio` | Base recipe + amazee.io. Key from a variable you name, or an amazee.io account created on the site. |

Pick one provider recipe in **Extend > Browse > Recipes** (`/admin/modules/browse/recipes`). It applies the base recipe too and asks for:

| Input | Meaning |
|---|---|
| Roles | Comma-separated role IDs that get the chat. Empty, the default, keeps the current roles, which is `authenticated` on a new install. Applying a provider recipe again leaves the roles alone. |
| Model | Model ID; it must support tool calling |
| Environment variable | Name of the variable with the API key |

With Drush:

```bash
drush recipe recipes/openintranet_ai_assistant_anthropic \
  --input=openintranet_ai_assistant.roles=authenticated \
  --input=openintranet_ai_assistant_anthropic.model=claude-sonnet-5-5
```

Apply a provider recipe again to switch provider, model or variable.

If the site already has an AI provider set up at **Configuration > AI > AI Infrastructure > AI Platform Providers**, the base recipe alone is enough: the assistant uses the default chat provider and model from **Configuration > AI > AI Infrastructure > Default Models for AI Operations**.

## Another provider

Any provider module for the [AI module](https://www.drupal.org/project/ai) works. Either set it up in the AI module's settings and apply the base recipe, or copy one of the provider recipes:

1. `composer require drupal/ai_provider_<name>`
2. Copy `openintranet_ai_assistant_openai` to `openintranet_ai_assistant_<name>`.
3. Change the module in `install:`, `provider:` (the provider's plugin ID) and the default model and variable.
4. If the provider's settings do not call the key setting `api_key` and the provider does not declare it, add `key_setting: <setting name>` next to `provider:`.

This needs no module code changes.

## Where the key lives

The key is never stored in the database or in exported config. The provider recipe creates a Key entity (`openintranet_ai_<provider>`) that reads the environment variable you named, and points the provider at it.

Set the variable wherever the web server gets its environment, for example in DDEV:

```bash
# .ddev/.env (not committed)
OPENAI_API_KEY=sk-...
```

then `ddev restart` and `drush cr`.

To read the key from a file instead, edit the key at **Configuration > System > Keys** and switch its provider to **File**. Applying a provider recipe again keeps a key you moved to another provider.

**Exception: amazee.io without a variable.** The amazee.io module creates an anonymous account and stores its token in a config-based key. That account has no budget. Validating an email address at **Configuration > AI > AI Infrastructure > AI Platform Providers > amazee.ai Authentication** (`/admin/config/ai/providers/amazeeio`) turns it into a team account, which still needs credit bought at amazee.io before it answers anything. Until then the chat answers that it is unavailable. With your own amazee.io key in a variable, also set the LLM host on that page.

## When the chat appears

The chat block shows only to roles with **Use the Open Intranet assistant**, and only while the assistant has a provider and a model and the provider's key is not empty. Without them there is no chat and no error. A variable set later counts as soon as PHP can read it, without a cache clear.

## Limits and cost

- 30 messages per user per hour by default (`openintranet_ai_assistant.settings:flood_limit`, `flood_window`; editable on the settings page).
- A run can take up to 8 model calls when the assistant needs several tools, and an unfinished answer gets up to 3 more runs (`max_continue_rounds`), so one message can take up to 32 calls. Budget for that.

## Changing things later

- Provider and model: **Configuration > AI > Tools & Automation > AI Assistants > Open Intranet Assistant**, or apply a provider recipe again.
- Instructions and tools: **Configuration > AI > Tools & Automation > AI Agents > Open Intranet Assistant**.
- Suggested questions in an empty chat (up to 4): the settings page, **Configuration > AI > Tools & Automation > Open Intranet assistant**.
- Look of the chat: the block's style is `module:openintranet_ai_assistant:openintranet.yml`; the colours follow the Open Intranet theme, and a theme can override the `--oi-chat-*` properties listed in the module README. Width and height come from the block settings.
