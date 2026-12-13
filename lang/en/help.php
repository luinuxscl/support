<?php

return [
    'groups' => [
        'support' => 'Support',
    ],

    'guides' => [
        'feedback_support' => [
            'title' => 'Feedback and support',
            'summary' => 'Send a request, attach a screenshot and follow its status.',
            'body' => <<<'MD'
## Create a request

1. Open the **Contact support** button in the sidebar or help center.
2. Pick the type: problem, improvement idea or question.
3. Describe what you expected and what happened.
4. Attach a screenshot if it helps explain the case.
5. Send the request.

The panel records the screen, version and technical context to speed up diagnosis. Never include passwords or sensitive data.

## Follow the status

In [My requests](/support?mine=1) you can see your tickets and their status: received, in progress, waiting for you, resolved or closed. You will get a notification when support replies.

## Reopen a case

If a resolved case still affects you, open it and use **Reopen request** to explain what is missing.
MD,
        ],
    ],

    'faq' => [
        'contact_support' => [
            'title' => 'How do I contact support?',
            'summary' => 'Create a request from the Contact support button.',
            'body' => 'Open **Contact support**, describe the problem and attach a screenshot if useful. The panel automatically adds the screen, version and technical context to speed up diagnosis.',
        ],
        'request_status' => [
            'title' => 'Where do I see my request status?',
            'summary' => 'Check your tickets in My requests.',
            'body' => 'Go to [My requests](/support?mine=1). Each ticket shows its status and the conversation. You will get a notification when support replies or changes the status.',
        ],
        'privacy' => [
            'title' => 'What data is sent in a support ticket?',
            'summary' => 'Images stay attached to the ticket and are never sent to AI.',
            'body' => 'The support assistant sends only the description you write; images stay attached to the ticket and are never sent to AI. Do not include passwords, tokens or unnecessary personal data.',
        ],
    ],
];
