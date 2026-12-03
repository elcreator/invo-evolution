<?php

declare(strict_types=1);

namespace EvoDemo\Invo\Content;

/**
 * What the demo puts into the CMS: templates (views/<alias>.latte files),
 * template variables, chunks and the page tree around the INVO app.
 *
 * INVO's own public screens (home, about, contact) are carried over word for
 * word; docs, pricing and legal pages are the kind of pages a Phalcon service
 * needs around it and nobody wants to deploy code for.
 */
final class DemoContent
{
    public const CATEGORY = 'INVO demo';

    /** view alias => [template name, description, TV names] */
    public const TEMPLATES = [
        'invo-home' => ['INVO: Landing', 'Hero from TVs, feature cards from the child pages', ['heroEyebrow', 'heroCtaText', 'heroCtaLink', 'heroImage']],
        'invo-page' => ['INVO: Page', 'A plain content page', []],
        'invo-docs' => ['INVO: Docs', 'Docs section: page tree, table of contents, previous/next', []],
        'invo-legal' => ['INVO: Legal', 'Terms, privacy and the like, with a table of contents', []],
        'invo-pricing' => ['INVO: Pricing', 'A landing listing its child pages as plans', []],
        'invo-plan' => ['INVO: Pricing plan', 'A plan: price, period, call to action in TVs', ['planPrice', 'planPeriod', 'planCta', 'planFeatured']],
        'invo-contact' => ['INVO: Contact', 'CMS text above the INVO contact form', ['contactButton']],
        'invo-error' => ['INVO: Error page', 'The 404 page', []],
    ];

    /** name => [caption, type, description, default, elements] */
    public const TVS = [
        'heroEyebrow' => ['Hero: eyebrow', 'text', 'Small line above the headline (the headline is the long title)', '', ''],
        'heroCtaText' => ['Hero: button text', 'text', '', 'Try it for free', ''],
        'heroCtaLink' => ['Hero: button link', 'text', 'Empty: the app\'s sign-up page', '', ''],
        'heroImage' => ['Hero: image', 'image', 'Empty: the Phalcon falcon', '', ''],
        'planPrice' => ['Plan: price', 'text', 'e.g. $12', '', ''],
        'planPeriod' => ['Plan: period', 'text', 'e.g. /month', '/month', ''],
        'planCta' => ['Plan: button text', 'text', '', 'Get started', ''],
        'planFeatured' => ['Plan: highlighted', 'checkbox', '', '', 'Highlight this plan==1'],
        'contactButton' => ['Contact: button text', 'text', '', 'Send message', ''],
    ];

    /** name => [description, markup] */
    public const CHUNKS = [
        'invoAnnouncement' => [
            'Bar above the navigation on every page, the app included; empty hides it',
            '<p>New: the INVO docs, pricing and legal pages are now edited in <a href="[~docs~]">Evolution CMS</a> - the app did not change a line.</p>',
        ],
        'invoFooter' => [
            'Footer text on every page',
            '<p><strong>INVO</strong> is the sample invoicing application of the Phalcon framework.</p>'
            . '<p>The app runs on Phalcon; these pages, the menu and this very footer are managed in Evolution CMS.</p>',
        ],
        'invoLoginAside' => [
            'Text beside the app\'s login form',
            '<h2>Invoices, kept<br>in good order.</h2><p>Create, send and track every invoice - and always know who has paid.</p>',
        ],
    ];

    /**
     * The page tree. 'home' => true marks the site start page, which the
     * installer takes over instead of creating; '[~alias~]' in content is
     * replaced by the installer with the document's [~id~] link tag.
     *
     * @return list<array<string, mixed>>
     */
    public static function pages(): array
    {
        return [
            [
                'home' => true,
                'alias' => 'index',
                'pagetitle' => 'Home',
                'longtitle' => 'Invoices, kept in good order.',
                'description' => 'INVO - free online invoicing',
                'template' => 'invo-home',
                'content' => '<p>Create, track and export your invoices online. Receive payments from your clients and improve your cash flow - all in one place.</p>',
                'tvs' => ['heroEyebrow' => 'Free online invoicing', 'heroCtaText' => 'Try it for free'],
                'children' => [
                    self::feature('manage-invoices', 'Manage invoices online', 'Create, track and export your invoices online. Automate recurring invoices and brand them with your own logo.'),
                    self::feature('dashboards', 'Dashboards & reports', 'Gain critical insight into how your business is doing - what sells, who your top customers are, and how quickly they pay.'),
                    self::feature('collaborate', 'Invite & collaborate', 'Share your workload - INVO supports multiple users with different permissions for a more productive, efficient team.'),
                ],
            ],
            [
                'alias' => 'pricing',
                'pagetitle' => 'Pricing',
                'longtitle' => 'Simple pricing for every ledger',
                'description' => 'INVO plans and prices',
                'template' => 'invo-pricing',
                'content' => '<p>Start for free and upgrade when your business grows. Every plan includes unlimited clients and products.</p>',
                'children' => [
                    self::plan('free', 'Free', '$0', 'For freelancers sending their first invoices.', ['Up to 5 invoices a month', 'One user', 'Companies and products'], 'Start for free', false),
                    self::plan('starter', 'Starter', '$12', 'For small teams that invoice every week.', ['Unlimited invoices', 'Up to 5 users', 'Recurring invoices', 'Email support'], 'Try Starter', true),
                    self::plan('business', 'Business', '$39', 'For companies with several ledgers.', ['Everything in Starter', 'Unlimited users', 'Dashboards and exports', 'Priority support'], 'Talk to us', false),
                ],
            ],
            [
                'alias' => 'docs',
                'pagetitle' => 'Documentation',
                'menutitle' => 'Docs',
                'longtitle' => 'INVO documentation',
                'description' => 'Everything you need to run your invoicing in INVO.',
                'template' => 'invo-docs',
                'isfolder' => 1,
                'content' => '<p>INVO keeps your customers, the products you sell and the invoices you send in one place. Start with the basics, then read about each part of the app.</p>'
                    . '<blockquote>This documentation is a set of pages in Evolution CMS. Add a page in the manager\'s resource tree and it appears in the navigation on the left; write <code>h2</code> and <code>h3</code> headings and they appear under "On this page".</blockquote>',
                'children' => [
                    [
                        'alias' => 'getting-started',
                        'pagetitle' => 'Getting started',
                        'description' => 'Create an account, sign in and find your way around.',
                        'introtext' => 'Create an account and sign in for the first time.',
                        'template' => 'invo-docs',
                        'content' => '<h2>Create an account</h2><p>Open <a href="[(base_url)]app/register">Sign up</a>, enter your name, a user name, your e-mail address and a password. Your account is active right away.</p>'
                            . '<h2>Sign in</h2><p>Use <a href="[(base_url)]app/session/index">Log in</a> with your user name or e-mail address. On this demo the account <code>demo</code> with the password <code>phalcon</code> is ready for you.</p>'
                            . '<h2>Find your way around</h2><p>Once signed in, the navigation switches to the app: <strong>Invoices</strong>, <strong>Companies</strong>, <strong>Products</strong> and your <strong>Profile</strong>. The <strong>Docs</strong> link brings you back here.</p>'
                            . '<h3>Signing out</h3><p>Use <em>Log out</em> in the top right corner. You are taken back to the home page.</p>',
                    ],
                    [
                        'alias' => 'managing-data',
                        'pagetitle' => 'Managing data',
                        'description' => 'The records invoices are made of.',
                        'introtext' => 'Customers, products and product types.',
                        'template' => 'invo-docs',
                        'isfolder' => 1,
                        'content' => '<p>An invoice names a customer and lists products. Keep both lists up to date and writing an invoice is a matter of picking from them.</p>',
                        'children' => [
                            [
                                'alias' => 'companies',
                                'pagetitle' => 'Companies',
                                'description' => 'The customers you invoice.',
                                'template' => 'invo-docs',
                                'content' => '<h2>Search companies</h2><p>Open <a href="[(base_url)]app/companies/index">Companies</a> and fill in any of the fields to search; leave them all empty to list every company.</p>'
                                    . '<h2>Add a company</h2><p>Use <em>+ New company</em>. A company has a name, a telephone number, an address and a city; all four are required.</p>'
                                    . '<h2>Edit or delete</h2><p>The search results have <em>Edit</em> and <em>Delete</em> links on every row.</p>',
                            ],
                            [
                                'alias' => 'products',
                                'pagetitle' => 'Products and product types',
                                'menutitle' => 'Products',
                                'description' => 'The items you put on invoices, grouped by type.',
                                'template' => 'invo-docs',
                                'content' => '<h2>Product types</h2><p>Every product belongs to a type, such as <em>Vegetables</em> or <em>Fruits</em>. Manage them under <a href="[(base_url)]app/producttypes/index">Products → Product types</a>. A type that products still use cannot be deleted.</p>'
                                    . '<h2>Products</h2><p>A product has a name, a type, a price and an active flag. Only active products are offered on new invoices.</p>'
                                    . '<h3>Prices</h3><p>Prices are stored with two decimals, in the currency of your account.</p>',
                            ],
                        ],
                    ],
                    [
                        'alias' => 'invoices',
                        'pagetitle' => 'Invoices',
                        'description' => 'Track what you billed and what was paid.',
                        'introtext' => 'Read the invoice list and its totals.',
                        'template' => 'invo-docs',
                        'content' => '<h2>The invoice list</h2><p><a href="[(base_url)]app/invoices/index">Invoices</a> lists every invoice with its number, customer, date, total and status.</p>'
                            . '<h2>Statuses</h2><table><tr><th>Status</th><th>Meaning</th></tr><tr><td>Paid</td><td>The customer paid the full amount.</td></tr><tr><td>Outstanding</td><td>Sent and not paid yet.</td></tr><tr><td>Rejected</td><td>The customer disputed the invoice.</td></tr></table>'
                            . '<h2>Totals</h2><p>The cards above the list add up paid, outstanding and rejected amounts.</p>',
                    ],
                    [
                        'alias' => 'account',
                        'pagetitle' => 'Account and profile',
                        'description' => 'How you appear on invoices.',
                        'introtext' => 'Change your name and e-mail address.',
                        'template' => 'invo-docs',
                        'content' => '<h2>Update your profile</h2><p>Open <a href="[(base_url)]app/invoices/profile">Profile</a> to change your full name and e-mail address. Both appear on the invoices you send.</p>'
                            . '<h2>Passwords</h2><p>Passwords are stored as bcrypt hashes and never shown anywhere.</p>',
                    ],
                    [
                        'alias' => 'how-it-works',
                        'pagetitle' => 'How this site is built',
                        'description' => 'A Phalcon application with its pages managed in Evolution CMS.',
                        'introtext' => 'Phalcon serves the app, Evolution CMS manages every page around it.',
                        'template' => 'invo-docs',
                        'content' => self::howItWorks(),
                    ],
                ],
            ],
            [
                'alias' => 'about',
                'pagetitle' => 'About',
                'longtitle' => 'About INVO',
                'template' => 'invo-page',
                'content' => '<p>This is a sample application for the <a href="https://phalcon.io">Phalcon Framework</a>. We expect to implement as many features as possible to show how the framework works and its potential. Please write us if you have any feedback or comments. Feel free to clone the code of this application <a href="https://github.com/phalcon/invo">here</a>. Thanks!</p>'
                    . '<p>The pages of this site are managed in <a href="https://evo.im">Evolution CMS</a>; see <a href="[~how-it-works~]">How this site is built</a>.</p>',
            ],
            [
                'alias' => 'contact',
                'pagetitle' => 'Contact',
                'description' => 'Send us a message and let us know how we can help.',
                'template' => 'invo-contact',
                'content' => '<p>Questions about INVO, a plan or your account? Write to us and we will get back to you within a few hours.</p>',
            ],
            [
                'alias' => 'legal',
                'pagetitle' => 'Legal',
                'template' => 'invo-legal',
                'isfolder' => 1,
                'hidemenu' => 1,
                'content' => '<h2>Our policies</h2><ul><li><a href="[~terms~]">Terms of Service</a></li><li><a href="[~privacy~]">Privacy Policy</a></li><li><a href="[~cookies~]">Cookie Policy</a></li></ul>',
                'children' => [
                    [
                        'alias' => 'terms',
                        'pagetitle' => 'Terms of Service',
                        'template' => 'invo-legal',
                        'content' => self::legal([
                            'Acceptance of the terms' => 'By creating an account or using INVO you agree to these terms. If you use INVO on behalf of a company, you accept them for that company.',
                            'Your account' => 'You are responsible for keeping your password secret and for everything done with your account. Tell us at once if you suspect unauthorised use.',
                            'Acceptable use' => 'Do not use INVO to send fraudulent invoices, to store data you have no right to store, or to disrupt the service for others.',
                            'Fees and payment' => 'Paid plans are billed in advance for each period. Prices are listed on the pricing page and may change with 30 days\' notice.',
                            'Termination' => 'You may close your account at any time. We may suspend accounts that break these terms.',
                            'Liability' => 'INVO is provided as is. To the extent the law allows, we are not liable for indirect or consequential losses.',
                            'Changes' => 'We may update these terms. The date at the top of this page tells you when they last changed.',
                        ]),
                    ],
                    [
                        'alias' => 'privacy',
                        'pagetitle' => 'Privacy Policy',
                        'template' => 'invo-legal',
                        'content' => self::legal([
                            'What we collect' => 'Your name, user name and e-mail address, and the companies, products and invoices you enter.',
                            'How we use it' => 'Only to provide the service: to sign you in, to show and send your invoices, and to answer your messages.',
                            'Sharing' => 'We do not sell your data. We share it only with processors that host the service for us, under contract.',
                            'Retention' => 'Your data is kept while your account exists and deleted within 30 days after you close it.',
                            'Your rights' => 'You may ask for a copy of your data, its correction or its deletion through the contact page.',
                        ]),
                    ],
                    [
                        'alias' => 'cookies',
                        'pagetitle' => 'Cookie Policy',
                        'template' => 'invo-legal',
                        'content' => self::legal([
                            'Session cookie' => 'One cookie keeps you signed in to the app. It is set when you sign in and removed when you close the browser.',
                            'No tracking' => 'This site sets no analytics or advertising cookies.',
                        ]),
                    ],
                ],
            ],
            [
                'alias' => 'page-not-found',
                'pagetitle' => 'Page not found',
                'template' => 'invo-error',
                'hidemenu' => 1,
                'searchable' => 0,
                'error_page' => true,
                'content' => '<p>Sorry, the page you accessed does not exist or was moved.</p>',
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function feature(string $alias, string $title, string $text): array
    {
        return [
            'alias' => $alias,
            'pagetitle' => $title,
            'introtext' => $text,
            'template' => 'invo-page',
            'hidemenu' => 1,
            'content' => '<p>' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</p>',
        ];
    }

    /**
     * @param list<string> $features
     * @return array<string, mixed>
     */
    private static function plan(string $alias, string $title, string $price, string $lead, array $features, string $cta, bool $featured): array
    {
        $items = implode('', array_map(static fn (string $f): string => '<li>' . htmlspecialchars($f, ENT_QUOTES, 'UTF-8') . '</li>', $features));

        return [
            'alias' => $alias,
            'pagetitle' => $title,
            'introtext' => $lead,
            'template' => 'invo-plan',
            'hidemenu' => 1,
            'content' => '<ul>' . $items . '</ul>',
            'tvs' => ['planPrice' => $price, 'planPeriod' => '/month', 'planCta' => $cta, 'planFeatured' => $featured ? '1' : ''],
        ];
    }

    /** @param array<string, string> $sections heading => paragraph */
    private static function legal(array $sections): string
    {
        $html = '<p>This is sample text for the INVO demo, not legal advice. Replace it in the manager.</p>';
        foreach ($sections as $heading => $text) {
            $html .= '<h2>' . htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') . '</h2><p>' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</p>';
        }

        return $html;
    }

    private static function howItWorks(): string
    {
        return '<p>INVO is the official sample application of the Phalcon framework. It was installed here unchanged - its controllers, forms, models and Volt views - and Evolution CMS was put around it for every page that is content rather than code.</p>'
            . '<h2>Two parts, one site</h2>'
            . '<table><tr><th>What you see</th><th>Served by</th><th>Changed in</th></tr>'
            . '<tr><td>Home, Pricing, Docs, About, Contact, Legal, 404</td><td>aPhalcon\'s front controller, from <code>views/invo-*.latte</code></td><td>Manager → Resources</td></tr>'
            . '<tr><td><code>/app/…</code>: sign in, invoices, companies, products, profile</td><td>INVO\'s <code>Phalcon\Mvc\Application</code>, mounted by aPhalcon</td><td>INVO\'s code</td></tr>'
            . '<tr><td>Navigation, footer, announcement bar, login text</td><td>the shared layout <code>views/invo-layout.latte</code></td><td>Manager → Resources (menu), Elements → Chunks</td></tr>'
            . '<tr><td>Templates of the pages</td><td>Latte files in <code>views/</code></td><td>Manager → Elements → Templates</td></tr>'
            . '</table>'
            . '<h2>One container, one database</h2>'
            . '<p><a href="https://github.com/elcreator/aPhalcon">aPhalcon</a> builds a single <code>Phalcon\Di</code> for the site, with its <code>db</code> opened on the CMS\'s own connection. INVO\'s services are registered into it, its models read <code>invo_*</code> tables next to the CMS\'s tables, and the same DI renders the CMS pages: a template asks it for the menu or the docs tree through <code>{phalcon(\'portal\')}</code>.</p>'
            . '<h3>Pages without the CMS parser</h3><p>With <code>frontend.takeover</code> on, a page request never reaches the CMS parser: aPhalcon resolves the path to a document through Phalcon\'s <code>db</code> and renders its template\'s Latte file with the document\'s fields and template variables. The response carries <code>X-Rendered-By: aPhalcon</code>.</p>'
            . '<h3>The app inside the layout</h3><p>INVO\'s <code>index.volt</code> is the only view replaced: it hands the rendered screen to <code>views/invo-app.latte</code>, so the app and the pages share one layout. INVO\'s home, about and contact screens redirect to the CMS pages that replaced them, and its flash messages travel there through the session.</p>'
            . '<h2>Editing the site</h2>'
            . '<ul><li>Change any text: open the page in the resource tree, edit, save.</li>'
            . '<li>Add a docs page: create a document under <em>Documentation</em> with the <em>INVO: Docs</em> template. Its <code>h2</code>/<code>h3</code> headings become the table of contents.</li>'
            . '<li>Add a plan: a child of <em>Pricing</em> with the <em>INVO: Pricing plan</em> template; tick <em>Plan: highlighted</em> to feature it.</li>'
            . '<li>Hide a page from the menu: <em>Show in menu</em> off. Reorder: drag it in the tree.</li>'
            . '<li>Messages sent through the contact form are listed on the manager\'s dashboard.</li></ul>'
            . '<h2>Hosting</h2><p>The CMS lives next to the public folder, not inside it: <code>php artisan site:link</code> linked the entry points into the web root, and nginx runs Evolution\'s <code>ng.inx</code> with its "outside the web root" lines.</p>';
    }
}
