/**
 * @file
 * Opens and closes the assistant's chat window.
 */
((Drupal, drupalSettings, once) => {
  const OPEN_KEY = `oiChatOpen:${drupalSettings.user?.uid}`;
  const TEASER_KEY = `oiChatTeaserSeen:${drupalSettings.user?.uid}`;
  const BUTTON_STATES = ['submit-button', 'loading-button', 'disabled-button'];

  // Blocked storage reads as null: chat starts closed, teaser shown.
  const storage = {
    get(key) {
      try {
        return localStorage.getItem(key);
      }
      catch {
        return null;
      }
    },
    set(key, value) {
      try {
        if (value === null) {
          localStorage.removeItem(key);
        }
        else {
          localStorage.setItem(key, value);
        }
      }
      // eslint-disable-next-line no-empty
      catch {}
    },
  };

  Drupal.behaviors.oiChat = {
    attach(context) {
      once('oi-chat', '.oi-chat', context).forEach((container) => {
        const launcher = container.querySelector('.oi-chat__launcher');
        const close = container.querySelector('.oi-chat__close');
        const clear = container.querySelector('.oi-chat__clear');
        const deepChat = container.querySelector('deep-chat');

        const setOpen = (open, moveFocus) => {
          container.classList.toggle('chat-open', open);
          container.classList.toggle('chat-collapsed', !open);
          launcher.setAttribute('aria-expanded', String(open));

          if (open) {
            storage.set(OPEN_KEY, '1');
            storage.set(TEASER_KEY, '1');
            container.classList.remove('oi-chat--teaser');
          }
          else {
            storage.set(OPEN_KEY, null);
          }

          if (!moveFocus) {
            return;
          }

          if (open && deepChat.shadowRoot?.querySelector('#text-input')) {
            deepChat.focusInput();
          }
          else if (open) {
            deepChat.addEventListener('render', () => deepChat.focusInput(), { once: true });
          }
          else {
            launcher.focus();
          }
        };

        // Intro messages are visible only while `oi-chat-has-messages` is absent.
        const setEmpty = (empty) => {
          container.classList.toggle('oi-chat--empty', empty);
          deepChat.classList.toggle('oi-chat-has-messages', !empty);
        };

        // DeepChat's icon button has no name; Stop is the state with no state class.
        let labelledButton = null;
        const labelSubmitButton = () => {
          const button = deepChat.shadowRoot?.querySelector(`.input-button:is(.${BUTTON_STATES.join(', .')})`);
          const messages = deepChat.shadowRoot?.querySelector('#messages');
          if (!button || !messages || button === labelledButton) {
            return;
          }
          labelledButton = button;
          messages.setAttribute('role', 'log');
          const update = () => {
            const stop = !BUTTON_STATES.some((state) => button.classList.contains(state));
            const label = stop ? Drupal.t('Stop') : Drupal.t('Send');
            button.setAttribute('aria-label', label);
            button.setAttribute('title', label);
            messages.setAttribute('aria-busy', String(stop || button.classList.contains('loading-button')));
          };
          update();
          new MutationObserver(update).observe(button, { attributes: true, attributeFilter: ['class'] });
        };
        // ai_chatbot re-renders DeepChat, which replaces the button without a render event.
        customElements.whenDefined('deep-chat').then(() => {
          labelSubmitButton();
          new MutationObserver(labelSubmitButton).observe(deepChat.shadowRoot, { childList: true, subtree: true });
        });

        container.classList.toggle('oi-chat--teaser', !storage.get(TEASER_KEY));
        setEmpty(!drupalSettings.ai_deepchat?.messages?.length);
        setOpen(Boolean(storage.get(OPEN_KEY)), false);

        launcher.addEventListener('click', () => setOpen(true, true));
        close.addEventListener('click', () => setOpen(false, true));
        container.addEventListener('keydown', (event) => {
          if (event.key === 'Escape' && container.classList.contains('chat-open')) {
            setOpen(false, true);
          }
        });

        // Defined by ai_chatbot once DeepChat has loaded.
        clear.addEventListener('click', (event) => {
          Drupal.clearDeepchatMessages?.(event);
        });
        // The agent prompt tells the model to write suggested questions as `#ask` links.
        deepChat.addEventListener('click', (event) => {
          const link = event.composedPath().find((element) => element.matches?.('a[href$="#ask"]'));
          if (link) {
            event.preventDefault();
            deepChat.submitUserMessage({ text: link.textContent.trim() });
          }
        });
        deepChat.addEventListener('message', () => setEmpty(false));
        deepChat.addEventListener('clear-messages', () => {
          const clearFocused = document.activeElement === clear;
          setEmpty(true);
          if (clearFocused) {
            close.focus();
          }
        });
      });
    },
  };
})(Drupal, drupalSettings, once);
