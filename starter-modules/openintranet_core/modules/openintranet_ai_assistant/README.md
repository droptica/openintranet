# Open Intranet AI Assistant

Chat assistant for Open Intranet. An AI agent answers questions using read-only tools that run as the person asking. Install it with the `openintranet_ai_assistant` recipe, or one of the `openintranet_ai_assistant_<provider>` recipes that also set up a provider and its key. See the recipe README.

## Access model

The model never sees more than the user could open in the UI:

- Every row a tool returns passes entity access (`access('view')`, in `AssistantToolBase::rows()`), so node grants, unpublished content and Open Intranet access lists apply.
- Every field value in a row passes field access; titles follow entity access.
- In `search_content` and `find_people`, a search hit counts only when a search word, or a form of it such as a plural, is found in a field the user may view; the index may hold text they cannot.
- People hidden from the employee directory, and blocked accounts, are never returned.
- Menu links come from the main, account and user menus after Drupal's own access check.
- Tools need the `use openintranet assistant` permission. So does the chat itself, also through `/api/deepchat`.

The system prompt is not a security layer.

## Data and privacy

- What a tool returns goes to the AI provider you configure: page, news and document text, and colleagues' names, job titles, phone numbers and managers when someone asks about people. Pick a provider whose data terms suit your organisation.
- Chat threads stay in the AI Assistant API's private tempstore for up to a week.
- The provider recipes set the site-wide default chat provider and model when none is set, and give the chosen roles the Deep Chat API permission. A role dropped from the list loses that permission unless another enabled assistant serves it.
- An amazee.io account created without a key variable keeps its token in config; keep it out of version control.

## Tools

| Tool | Source |
|---|---|
| `search_content` | Search API index `db_index_content` |
| `load_content` | One node, full text |
| `list_news` | Published `article` nodes, newest first |
| `list_events` | Published `event` nodes by `field_event_date` |
| `find_people` | Search API index `db_index_users`, department and office filters |
| `find_documents` | The document library search (`openintranet_documents.document_manager`); each row has the folder path the user may see and a link to its page |
| `find_page` | The `main`, `account` and `navigation-user-links` menus |

## Code layout

| Namespace | Holds |
|---|---|
| `Assistant` | The IDs every part shares: the assistant/agent ID and the chat permission |
| `Chat\` | The chat runtime: the agent runner decorator (permission, rate limit), `AgentContinuation` (runs the agent until it has answered), `ReplyFinisher` (reply processors), `ReplyStream` (a streamed reply), `ClientConnectionInterface` (notices Stop), `ChatWidget` (the chat window), `OwnHostLinkProcessor` (turns links to this site into paths), the availability check behind the block and the settings page, and `LinkUnescapingHostnameFilter`, which replaces the site-wide AI link filter to repair `\/` in link targets before checking them |
| `Retrieval\` | Reading the site as the user. Shared: `ViewableTextInterface` (field access), `MatchExcerptInterface` (a search hit counts only in viewable text), `IndexSearchInterface`, `ToolOutput`, `Text`, `WordForms` (a word and its plural or longer form count as one), and `Summary\` (the row builder chain, its interface, base and fallback). Per domain: `Node\`, `User\` (row builders, and `EmployeeDirectoryInterface`: who is listed and how people are found), `Document\` and `Menu\` (`AccessibleMenuLinksInterface`, `PageMatcher`) |
| `Setup\` | What the recipes run: `ProviderConfiguratorInterface`, key entities, keyless setups, roles |
| `Plugin\ConfigAction\` | The recipe actions `setOpenIntranetAssistantRoles` and `setupOpenIntranetAssistantProvider` |
| `Form\` | The settings page |
| `Hook\` | Block access, the chat window on the assistant's block, the DeepChat style |
| `Plugin\tool\Tool\` | `AssistantToolBase`, and the tools in `Node\`, `User\`, `Document\` and `Menu\`, matching `Retrieval\` |

Tools read text and search through `Retrieval\`, and every entity they return goes through `AssistantToolBase::rows()`. Config actions use only `Setup\`. The block hook uses `Chat\AssistantAvailabilityInterface`. Services are registered under their interface name, `FooInterface` for `Foo`. The two decorators replace contrib services. Tagged services (row builders, reply processors, keyless setups) are registered under their class names.

The assistant (`ai_assistant`, the chat front end) and the agent (`ai_agent`, which runs the tools) are two config entities that share the ID `openintranet_assistant`.

## Chat window

The base recipe places the assistant's `ai_deepchat_block` in the `openintranet_theme` content region; under another theme, place it yourself. The block keeps the AI Chatbot block and its runtime; `ChatWidget` swaps the window around it. Other DeepChat blocks, and the assistant's block in the toolbar, keep the AI Chatbot window.

- Template `ai-deepchat--openintranet-assistant.html.twig` and the `chat` library (`css/chat.css`, `js/chat.js`): launcher, teaser, header with clear and close buttons, disclaimer. Open state and "teaser seen" are kept in `localStorage`.
- `deepchat_styles/openintranet.yml`: messages, input, send button, lists, folder links (`a[href*='/documents/folder/']`), suggestions and the "Looking it up…" placeholder. Replies are filtered HTML without classes, so the styles target elements and link targets.
- Colours are custom properties on `:root` in `css/chat.css`, also used by `deepchat_styles/openintranet.yml`: `--oi-chat-primary`, `--oi-chat-primary-dark`, `--oi-chat-on-primary`, `--oi-chat-accent`, `--oi-chat-accent-surface`, `--oi-chat-text`, `--oi-chat-text-muted`, `--oi-chat-border`, `--oi-chat-border-strong`, `--oi-chat-surface`, `--oi-chat-surface-soft`, `--oi-chat-success`. Most follow the matching `--oi-*` property of the Open Intranet theme and fall back to the design's colours under other themes. Size: `--oi-chat-width`, `--oi-chat-height`.
- In an empty chat, the greeting is followed by the suggested questions from the settings. DeepChat sends a suggestion's text when it is clicked and drops the list with the next message.
- With `stream` on, the reply shows while it is written and the send button turns into Stop. ai_agents runs the tool rounds inside the stream, so `max_continue_rounds` applies only without streaming. A link shows only once it is complete and processed; text is held back for up to 2 KB. Stop ends the run and keeps the text so far, without a half-written link. PHP notices Stop only on the next write, so Stop while the agent is still calling tools lets the run finish. An error during the stream ends the reply with the "unavailable" message and is logged. With `stream` off, the send button is greyed out while the reply is pending. The setting overrides the block's own Stream options.
- The agent's prompt asks it to write questions it suggests as `[question](#ask)` links. They look like the suggestion chips, and `chat.js` sends the question when one is clicked. Lists whose items start with another link get bordered rows; other lists get bullets.
- The user's avatar is their initials, from `field_first_name` and `field_last_name` or else the display name, unless the user has a picture. The assistant's avatar is `images/assistant.svg` unless the block sets a bot image.

## Extending

**A tool for something new**, for example a Search API index of your own:

1. A `#[Tool]` plugin in your module that extends `AssistantToolBase`. Use `Assistant::PERMISSION` as its permission, `$this->limit()` for the `limit` input, `$this->rows()` to turn entities into rows, which drops what the user may not view, and `$this->output` to return them. `Node\SearchContent` is a short example.
2. If the tool returns an entity type no builder describes yet, add a row builder, described below. Without one, rows fall back to id, title and url.
3. Enable the tool on the agent (**Configuration > AI > Tools & Automation > AI Agents**, or the `tools:` list in `ai_agents.ai_agent.openintranet_assistant`) and add a line to the "Which tool" part of the agent's instructions, or the model will not know when to use it.

**Other extension points:**

- **Rows for another entity type or bundle:** a service implementing `Retrieval\Summary\SummaryBuilderInterface`, tagged `openintranet_ai_assistant.summary_builder`. The highest priority that applies wins; the built-in builders use 0 (10 for events) and the fallback -100, so use a priority above 0 to replace a built-in row. `Retrieval\Node\EventSummaryBuilder` is an example that wraps the node row. Builders inject only the services they use.
- **Rewriting replies:** a service implementing `Chat\ReplyProcessorInterface`, tagged `openintranet_ai_assistant.reply_processor`. Higher priority runs first. A streamed reply reaches it in parts; a markdown link is held back until it is complete, for up to 2 KB.
- **Another AI provider:** no code. The `setupOpenIntranetAssistantProvider` config action works with any provider plugin; pass `model` and, when the provider does not declare it in `getSetupData()` and does not use `api_key`, `key_setting`. See the recipe README.
- **A provider set up without a key variable:** a service implementing `Setup\KeylessSetupInterface`, tagged `openintranet_ai_assistant.keyless_setup` (see `AmazeeTrialSetup`).
- **Another rate limit:** replace the `Chat\ChatRateLimiterInterface` service.
- **Other directory rules** (who is listed, which fields filter people): replace the `Retrieval\User\EmployeeDirectoryInterface` service.
- **Other excerpts or hit rules:** replace the `Retrieval\MatchExcerptInterface` service.
- **Other agents:** add their IDs to `openintranet_ai_assistant.settings:agents` to give them the rate limit, the continuation and the reply processing. Hiding the chat block without a provider, and the settings page, cover only `openintranet_assistant`.

## Settings

**Configuration > AI > Tools & Automation > Open Intranet assistant** (`/admin/config/ai/openintranet-assistant`, permission `administer openintranet assistant`) shows whether the chat is available, links to the assistant, agent, provider and key pages, and edits the limits, the suggested questions and streaming. Provider and model are changed on the assistant itself.

`openintranet_ai_assistant.settings`: `agents`, `flood_limit` (30), `flood_window` (3600 s), `max_continue_rounds` (3), `suggestions` (questions shown in an empty chat; at most 4, checked on save), `stream` (false; stream replies with a Stop button), `provider_key_settings` (written by the provider action: which provider setting holds the key ID).
