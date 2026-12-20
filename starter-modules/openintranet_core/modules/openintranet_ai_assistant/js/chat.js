/**
 * @file
 * Opens and closes the assistant's chat window.
 */
((Drupal, drupalSettings, once) => {
  const OPEN_KEY = 'oiChatOpen';
  const TEASER_KEY = 'oiChatTeaserSeen';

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
            localStorage.setItem(OPEN_KEY, '1');
            localStorage.setItem(TEASER_KEY, '1');
            container.classList.remove('oi-chat--teaser');
          }
          else {
            localStorage.removeItem(OPEN_KEY);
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

        container.classList.toggle('oi-chat--teaser', !localStorage.getItem(TEASER_KEY));
        setEmpty(!drupalSettings.ai_deepchat?.messages?.length);
        setOpen(Boolean(localStorage.getItem(OPEN_KEY)), false);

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
