/**
 * @file
 * Adds version information to the Navigation sidebar.
 */

/**
 * @param {Object} Drupal
 *   The main Drupal object.
 * @param {Object} once
 *   The once object.
 */
(function navigationExtra(Drupal, once) {
  /**
   * Adds version information to the Navigation sidebar.
   *
   * @type {Drupal~behavior}
   *
   * @prop {Drupal~behaviorAttach} attach
   *   Attaches the version behavior to the navigation bar.
   */
  Drupal.behaviors.navigationExtraEnvironment = {
    /**
     * @param {Document|Element} context
     *   The document context to execute the attach in.
     * @param {Object} drupalSettings
     *   The drupal settings object.
     */
    attach: (context, drupalSettings) => {
      const environment = drupalSettings.navigation_extra.environment;
      const version = drupalSettings.navigation_extra.version;
      if (!environment || !version) {
        return;
      }

      const doc = document.documentElement;
      doc.style.setProperty('--env-background', environment.background);
      doc.style.setProperty('--env-color', environment.color);

      once(
        'navigation-extra--environment',
        '.admin-toolbar__header',
        context,
      ).forEach((header) => {
        header.classList.add('navigation-extra--env');
      });

      const getUpdatesTooltip = (
        securityUpdates,
        coreUpdates,
        contribUpdates,
      ) => {
        if (securityUpdates) {
          if (coreUpdates && contribUpdates) {
            return Drupal.formatPlural(
              securityUpdates,
              'There is 1 security update needed and @core core and @contrib contrib updates available',
              'There are @count security updates needed and @core core and @contrib contrib updates available',
              { '@core': coreUpdates, '@contrib': contribUpdates },
            );
          }
          if (coreUpdates) {
            return Drupal.formatPlural(
              securityUpdates,
              'There is 1 security update needed and @core core update available',
              'There are @count security updates needed and @core core updates available',
              { '@core': coreUpdates },
            );
          }
          if (contribUpdates) {
            return Drupal.formatPlural(
              securityUpdates,
              'There is 1 security update needed and @contrib contrib update available',
              'There are @count security updates needed and @contrib contrib updates available',
              { '@contrib': contribUpdates },
            );
          }
          return Drupal.formatPlural(
            securityUpdates,
            'There is 1 security update needed',
            'There are @count security updates needed',
          );
        }
        if (coreUpdates && contribUpdates) {
          return Drupal.t(
            'There are @core core and @contrib contrib updates available',
            { '@core': coreUpdates, '@contrib': contribUpdates },
          );
        }
        if (coreUpdates) {
          return Drupal.formatPlural(
            coreUpdates,
            'There is 1 core update available',
            'There are @count core updates available',
          );
        }
        return contribUpdates
          ? Drupal.formatPlural(
              contribUpdates,
              'There is 1 contrib update available',
              'There are @count contrib updates available',
            )
          : '';
      };

      const addUpdateIndicator = (container, updates) => {
        const securityUpdates = Number(updates.security) || 0;
        const coreUpdates = Number(updates.core) || 0;
        const contribUpdates = Number(updates.contrib) || 0;
        const totalUpdates = coreUpdates + contribUpdates;
        if (!totalUpdates) {
          return;
        }

        const indicator = document.createElement(updates.url ? 'a' : 'span');
        const securityUpdate = securityUpdates > 0;
        indicator.className = 'navigation-extra--version-updates';
        indicator.classList.toggle(
          'navigation-extra--version-updates--security',
          securityUpdate,
        );
        if (updates.url) {
          indicator.href = updates.url;
        }
        const icon = document.createElementNS(
          'http://www.w3.org/2000/svg',
          'svg',
        );
        icon.setAttribute('viewBox', '0 0 24 24');
        icon.setAttribute('aria-hidden', 'true');
        const shape = document.createElementNS(
          'http://www.w3.org/2000/svg',
          securityUpdate ? 'path' : 'circle',
        );
        if (securityUpdate) {
          shape.setAttribute(
            'd',
            'M12 1 22 5v6c0 5.55-3.84 10.74-10 12-6.16-1.26-10-6.45-10-12V5l10-4Z',
          );
        } else {
          shape.setAttribute('cx', '12');
          shape.setAttribute('cy', '12');
          shape.setAttribute('r', '10');
        }
        icon.append(shape);
        const text = document.createElementNS(
          'http://www.w3.org/2000/svg',
          'text',
        );
        text.setAttribute('x', '12');
        text.setAttribute('y', securityUpdate ? '14' : '15');
        text.setAttribute('text-anchor', 'middle');
        text.textContent = securityUpdate ? securityUpdates : totalUpdates;
        icon.append(text);
        indicator.append(icon);
        indicator.title = getUpdatesTooltip(
          securityUpdates,
          coreUpdates,
          contribUpdates,
        );
        if (!updates.url) {
          indicator.setAttribute('role', 'img');
        }
        indicator.setAttribute('aria-label', indicator.title);
        container.append(indicator);
      };

      const createVersionLabel = () => {
        const label = document.createElement('a');
        label.className =
          'toolbar-button toolbar-button--collapsible navigation-extra--version-link';
        label.href = version.url;
        label.title = version.description;
        label.setAttribute('aria-label', version.description);
        label.setAttribute('data-drupal-tooltip', version.description);
        label.setAttribute(
          'data-drupal-tooltip-class',
          'admin-toolbar__tooltip',
        );
        const labelText = document.createElement('span');
        labelText.className = 'toolbar-button__label';
        labelText.setAttribute('data-toolbar-text', '');
        labelText.textContent = version.title;
        label.append(labelText);
        return label;
      };

      const decorateLogo = () => {
        if (version.placement !== 'logo' || !version.title || !version.url) {
          return false;
        }
        const logo = document.querySelector(
          '#admin-toolbar .admin-toolbar__logo',
        );
        if (!logo) {
          return false;
        }
        once('navigation-extra--version-link', logo).forEach((link) => {
          if (version.link_logo) {
            link.href = version.url;
            link.title = version.description;
            link.setAttribute('aria-label', version.description);
          }
          const logoWithUpdates = document.createElement('div');
          logoWithUpdates.className = 'navigation-extra--version-logo';
          link.parentNode.insertBefore(logoWithUpdates, link);
          logoWithUpdates.append(link);
          addUpdateIndicator(logoWithUpdates, version.updates || {});
          link.insertAdjacentElement('afterend', createVersionLabel());
        });
        return true;
      };

      const decorateBlock = () => {
        if (version.placement !== 'block') {
          return false;
        }
        once(
          'navigation-extra--version-block',
          '.navigation-extra--version-block-link',
          context,
        ).forEach((link) => {
          addUpdateIndicator(link, version.updates || {});
        });
        return (
          document.querySelector('.navigation-extra--version-block-link') !==
          null
        );
      };

      const decorate =
        version.placement === 'block' ? decorateBlock : decorateLogo;
      if (
        !decorate() &&
        once('navigation-extra--version-observer', document.documentElement)
          .length
      ) {
        const observer = new MutationObserver(() => {
          if (decorate()) {
            observer.disconnect();
          }
        });
        observer.observe(document.documentElement, {
          childList: true,
          subtree: true,
        });
      }
    },
  };
})(Drupal, once);
