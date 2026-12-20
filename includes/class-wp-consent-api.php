<?php
/**
 * WP Consent API Integration
 *
 * Integrates Cookifi with the WP Consent API plugin for interoperability
 * with other WordPress plugins that rely on standardized consent checking.
 *
 * @see https://wordpress.org/plugins/wp-consent-api/
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class Cookifi_WP_Consent_API {

    /**
     * Initialize WP Consent API integration
     */
    public function init() {
        // Only initialize if WP Consent API is available
        if (!$this->is_active()) {
            return;
        }

        // Register Cookifi as a compliant consent management plugin
        add_filter(
            'wp_consent_api_registered_' . plugin_basename(COOKIFI_PLUGIN_FILE),
            '__return_true'
        );

        // Set default consent type (will be updated client-side based on region)
        add_filter('wp_get_consent_type', array($this, 'get_consent_type'), 10, 1);
    }

    /**
     * Check if WP Consent API is active
     *
     * @return bool True if WP Consent API functions are available
     */
    public function is_active() {
        return function_exists('wp_set_consent');
    }

    /**
     * Get consent type - defaults to optin (GDPR-style)
     * Actual region-based consent type is set client-side by JavaScript
     *
     * @param string $consent_type Current consent type
     * @return string Consent type (optin or optout)
     */
    public function get_consent_type($consent_type) {
        // Default to optin (GDPR regions) - JavaScript will update dynamically based on region
        return 'optin';
    }

    /**
     * Generate the WP Consent API integration JavaScript
     *
     * This script bridges Cookifi's consent events to the WP Consent API,
     * allowing other plugins to check consent status via wp_has_consent().
     *
     * @return string JavaScript code for integration
     */
    public function get_integration_script() {
        return <<<'JAVASCRIPT'
(function() {
    'use strict';

    // EU/EEA and other strict consent regions (require opt-in)
    var OPTIN_REGIONS = [
        'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR',
        'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL',
        'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE',
        'IS', 'LI', 'NO',
        'GB', 'CH'
    ];

    // Check if WP Consent API is available
    if (typeof wp_set_consent !== 'function') {
        return;
    }

    /**
     * Convert Cookifi consent boolean to WP Consent API value
     * @param {boolean|null} value - Cookifi consent value
     * @returns {string} 'allow', 'deny', or '' (not set)
     */
    function toWpConsent(value) {
        if (value === true) return 'allow';
        if (value === false) return 'deny';
        return '';
    }

    /**
     * Determine consent type based on region
     * @param {string|string[]|null} region - Region code(s) from Cookifi
     * @returns {string} 'optin' or 'optout'
     */
    function getConsentType(region) {
        if (!region) return 'optin';

        var regions = Array.isArray(region) ? region : [region];

        for (var i = 0; i < regions.length; i++) {
            if (OPTIN_REGIONS.indexOf(regions[i].toUpperCase()) !== -1) {
                return 'optin';
            }
        }

        return 'optout';
    }

    /**
     * Set consent type for WP Consent API
     * @param {string|null} region - Region code from Cookifi
     */
    function setConsentType(region) {
        var consentType = getConsentType(region);
        window.wp_consent_type = consentType;
        document.dispatchEvent(new CustomEvent('wp_consent_type_defined'));
    }

    /**
     * Sync Cookifi consent to WP Consent API
     * @param {Object} detail - Consent detail from Cookifi event
     */
    function syncConsent(detail) {
        // Map Cookifi categories to WP Consent API categories
        wp_set_consent('marketing', toWpConsent(detail.marketing));
        wp_set_consent('statistics', toWpConsent(detail.analytics));
        wp_set_consent('preferences', toWpConsent(detail.preferences));

        // statistics-anonymous follows analytics consent
        if (detail.analytics === true) {
            wp_set_consent('statistics-anonymous', 'allow');
        } else if (detail.analytics === false) {
            wp_set_consent('statistics-anonymous', 'deny');
        }

        // Functional is always allowed
        wp_set_consent('functional', 'allow');
    }

    /**
     * Initialize from window.cookifi if already available
     */
    function initFromCookifi() {
        if (!window.cookifi) return;

        if (window.cookifi.region !== null) {
            setConsentType(window.cookifi.region);
        }

        if (window.cookifi.marketing !== null ||
            window.cookifi.analytics !== null ||
            window.cookifi.preferences !== null) {
            syncConsent({
                marketing: window.cookifi.marketing,
                analytics: window.cookifi.analytics,
                preferences: window.cookifi.preferences
            });
        }
    }

    // Listen for Cookifi initialization
    window.addEventListener('cookifiOnInit', function() {
        if (window.cookifi && window.cookifi.region) {
            setConsentType(window.cookifi.region);
        }
    });

    // Listen for consent load (existing consent from storage)
    window.addEventListener('cookifiOnConsentLoad', function(e) {
        if (window.cookifi && window.cookifi.region) {
            setConsentType(window.cookifi.region);
        }
        if (e.detail) {
            syncConsent(e.detail);
        }
    });

    // Listen for consent updates (user changes consent)
    window.addEventListener('cookifiOnConsentUpdate', function(e) {
        if (e.detail) {
            syncConsent(e.detail);
        }
    });

    // Try to initialize immediately if Cookifi is already loaded
    if (document.readyState === 'complete') {
        initFromCookifi();
    } else {
        window.addEventListener('load', initFromCookifi);
    }
})();
JAVASCRIPT;
    }
}
