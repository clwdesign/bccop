<?php

namespace Drupal\bccop_certifications\Form;

use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Language\Language;
use Drupal\Core\Link;
use Drupal\Core\Render\Markup;
use Drupal\Core\Url;
use Drupal\user\Entity\User;
use Drupal\weaver_custom\Twig\WeaverIcon;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Form controller for the bccop_certification entity edit forms.
 *
 * @ingroup bccop_certification
 */
class BCCOPCertificationForm extends ContentEntityForm {

  /**
   * Renders Font Awesome icons (weaver_custom).
   */
  protected WeaverIcon $weaverIcon;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    $instance = parent::create($container);
    $instance->weaverIcon = $container->get('weaver_custom.twig.WeaverIcon');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    /* @var $entity \Drupal\bccop_certifications\Entity\BCCOPCertification */
    $form = parent::buildForm($form, $form_state);
    $entity = $this->entity;

    $form['#attributes']['novalidate'] = TRUE;

    $form['buttons_start'] = [
      '#markup' => '<div class="d-flex align-items-start justify-content-between flex-wrap">',
      '#weight' => -9999,
    ];

    if ($entity->id() != null) {
      $certification_url = $entity->toUrl();
      $certification_url_options = [
        'attributes' => [
          'class' => [
            'btn', 'btn-blue'
          ],
        ],
      ];
      $certification_url->setOptions($certification_url_options);
      $certification_text = $this->weaverIcon->weaver_icon('file', ['type' => 'solid', 'class' => 'bccop-button-icon-start']) . $this->t('Back to certification');
      $certification_markup = Markup::create($certification_text);
      $certification_link = Link::fromTextAndUrl($certification_markup, $certification_url);
      $form['order_link'] = [
        '#type' => 'markup',
        '#markup' => '<p class="mb-4">' . $certification_link->toString() . '</p>',
        '#weight' => -9999,
      ];

      // if ($entity->getPacsMember()) {
      //   $member_url = URL::fromRoute('entity.pacs_member.edit_form', ['pacs_member' => $entity->getPacsMember()->id()]);
      //   $member_url->setOptions($certification_url_options);
      //   $member_text = '<i class="fa-solid fa-user mr-2"></i>' . t('Go to Operator Profile');
      //   $member_markup = Markup::create($member_text);
      //   $member_link = Link::fromTextAndUrl($member_markup, $member_url);
      //   $form['member_link'] = [
      //     '#type' => 'markup',
      //     '#markup' => '<p class="mb-4">' . $member_link->toString() . '</p>',
      //     '#weight' => -9999,
      //   ];
      // }
    }

    $form['buttons_end'] = [
      '#markup' => '</div>',
      '#weight' => -9997,
    ];

    if ($this->currentUser()->hasPermission('edit bccop_certification entity') == FALSE) {
      $form['name']['#access'] = false;

      $form['actions']['submit']['#value'] = t('Save certification');
      $form['actions']['submit']['#attributes']['class'][] = 'btn-lg';
    }

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    parent::validateForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state) {
    $status = parent::save($form, $form_state);

    $entity = $this->entity;

    if ($status == SAVED_UPDATED) {
      $message = $this->t('The certification %feed has been updated.', ['%feed' => $entity->label()]);
    } else {
      $message = $this->t('The certification %feed has been added.', ['%feed' => $entity->label()]);
    }

    $this->messenger()->addMessage($message);

    return $status;
  }
}
