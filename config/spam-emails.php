<?php

/*
| Spam / throwaway email detection (App\Support\SpamEmail).
| Admin › Settings › Authentication toggles it (block_spam_emails) and can add
| extra blocked domains (blocked_email_domains, one per line).
*/

return [
    // Providers that ignore dots in the local part (a.b.c@gmail.com == abc@gmail.com).
    'dot_insensitive_domains' => ['gmail.com', 'googlemail.com'],

    // More dots than this in a Gmail local part is treated as dot-stuffing.
    // "john.smith" (1) and "john.a.smith" (2) pass; "uf.o.yas.eg.u6.2" (5) does not.
    'max_gmail_dots' => 2,

    // Gmail local parts made of many 1-2 character pieces, e.g. "u.f.o.y.a.s".
    'max_short_segments' => 2,

    // Well-known disposable / temporary inbox providers.
    'disposable_domains' => [
        '10minutemail.com', '10minutemail.net', '20minutemail.com', '33mail.com',
        'burnermail.io', 'mailinator.com', 'mailinator.net', 'mailinator2.com',
        'guerrillamail.com', 'guerrillamail.net', 'guerrillamail.org', 'guerrillamail.biz',
        'guerrillamail.de', 'guerrillamailblock.com', 'sharklasers.com', 'grr.la', 'pokemail.net', 'spam4.me',
        'yopmail.com', 'yopmail.net', 'yopmail.fr', 'cool.fr.nf', 'jetable.fr.nf',
        'temp-mail.org', 'temp-mail.io', 'tempmail.com', 'tempmail.net', 'tempmail.dev', 'tempmailo.com',
        'tempr.email', 'tempail.com', 'temporary-mail.net', 'tmpmail.org', 'tmpmail.net', 'tmail.ws',
        'trashmail.com', 'trashmail.net', 'trashmail.de', 'trash-mail.com', 'wegwerfmail.de',
        'getnada.com', 'nada.email', 'dispostable.com', 'maildrop.cc', 'mailnesia.com', 'mintemail.com',
        'throwawaymail.com', 'fakeinbox.com', 'fakemail.net', 'mohmal.com', 'emailondeck.com',
        'spamgourmet.com', 'moakt.com', 'mailcatch.com', 'mytemp.email', 'inboxkitten.com',
        '1secmail.com', '1secmail.net', '1secmail.org', 'emailfake.com', 'email-fake.com',
        'fakemailgenerator.com', 'mail.tm', 'mailpoof.com', 'discard.email', 'dropmail.me',
        'minuteinbox.com', 'luxusmail.org', 'tempinbox.com', 'spambox.us', 'mailsac.com',
        'harakirimail.com', 'anonaddy.me', 'mvrht.net', 'byom.de', 'trbvm.com', 'vomoto.com',
        'cuvox.de', 'dayrep.com', 'einrot.com', 'fleckens.hu', 'gustr.com', 'jourrapide.com',
        'rhyta.com', 'superrito.com', 'teleworm.us', 'armyspy.com',
    ],
];
