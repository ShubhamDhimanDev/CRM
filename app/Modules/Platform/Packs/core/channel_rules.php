<?php

/**
 * How a lead's channel is worked out (DES-0007 K10), tried in this order;
 * the first rule whose conditions all hold wins. Ad clicks come first, then
 * what the link says, then the site the visitor came from.
 */
$searchClicks = ['gclid', 'gbraid', 'wbraid', 'msclkid'];
$socialClicks = ['fbclid', 'ctwa_clid', 'ttclid'];
$socialSources = ['facebook', 'fb', 'instagram', 'ig', 'meta', 'tiktok', 'linkedin', 'twitter', 'x', 'pinterest', 'snapchat', 'reddit', 'youtube'];
$socialSites = ['facebook.com', 'fb.com', 'fb.me', 'instagram.com', 'tiktok.com', 'linkedin.com', 'lnkd.in', 'twitter.com', 'x.com', 't.co', 'pinterest.*', 'youtube.com', 'reddit.com', 'snapchat.com', 'threads.net', 'threads.com', 'whatsapp.com'];
$searchSites = ['google.*', 'bing.com', 'yahoo.*', 'duckduckgo.com', 'ecosia.org', 'baidu.com', 'yandex.*', 'startpage.com', 'search.brave.com'];

return [
    ['key' => 'search_ad_click', 'name' => 'Click on a search ad', 'conditions' => ['click_ids' => $searchClicks], 'channel' => 'paid_search'],
    ['key' => 'social_ad_click', 'name' => 'Click on a social ad', 'conditions' => ['click_ids' => $socialClicks], 'channel' => 'paid_social'],
    ['key' => 'ad_platform_form', 'name' => 'Form on an ad platform', 'conditions' => ['source_types' => ['ad_platform']], 'channel' => 'paid_social'],
    ['key' => 'social_ad_link', 'name' => 'Link tagged as a social ad', 'conditions' => ['utm_medium' => ['paid_social', 'cpm']], 'channel' => 'paid_social'],
    ['key' => 'social_cpc_link', 'name' => 'Paid link on a social site', 'conditions' => ['utm_medium' => ['cpc', 'ppc'], 'utm_source' => $socialSources], 'channel' => 'paid_social'],
    ['key' => 'search_ad_link', 'name' => 'Link tagged as a search ad', 'conditions' => ['utm_medium' => ['cpc', 'ppc', 'paid_search']], 'channel' => 'paid_search'],
    ['key' => 'email_link', 'name' => 'Link in an email', 'conditions' => ['utm_medium' => ['email', 'e-mail', 'newsletter']], 'channel' => 'email'],
    ['key' => 'social_link', 'name' => 'Link tagged as social', 'conditions' => ['utm_medium' => ['social', 'organic_social']], 'channel' => 'organic_social'],
    ['key' => 'social_site', 'name' => 'Visit from a social site', 'conditions' => ['referrer_domains' => $socialSites], 'channel' => 'organic_social'],
    ['key' => 'search_site', 'name' => 'Visit from a search engine', 'conditions' => ['referrer_domains' => $searchSites], 'channel' => 'organic_search'],
    ['key' => 'other_site', 'name' => 'Visit from another site', 'conditions' => ['has_referrer' => true], 'channel' => 'referral'],
    ['key' => 'direct_visit', 'name' => 'Nothing known', 'conditions' => ['has_referrer' => false, 'has_utm' => false], 'channel' => 'direct'],
];
