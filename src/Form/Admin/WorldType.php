<?php

declare(strict_types=1);

namespace FrankProjects\UltimateWarfare\Form\Admin;

use FrankProjects\UltimateWarfare\Entity\World;
use FrankProjects\UltimateWarfare\Form\Admin\World\ResourcesType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\Positive;
use Symfony\Component\Validator\Constraints\PositiveOrZero;

/** @extends AbstractType<null> */
class WorldType extends AbstractType
{
    #[\Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add(
                'name',
                TextType::class,
                [
                    'label' => 'label.name',
                    'constraints' => [
                        new Length(min: 4)
                    ],
                    'empty_data' => ''
                ]
            )
            ->add(
                'description',
                TextareaType::class,
                [
                    'label' => 'label.description',
                    'attr' => array('cols' => 70, 'rows' => 8),
                    'constraints' => [
                        new Length(min: 4)
                    ],
                    'empty_data' => ''
                ]
            )
            ->add(
                'public',
                CheckboxType::class,
                [
                    'label' => 'label.public',
                    'required' => false
                ]
            )
            ->add(
                'maxPlayers',
                IntegerType::class,
                [
                    'label' => 'label.maxPlayers',
                    'constraints' => [
                        new Positive()
                    ],
                    'empty_data' => '0'
                ]
            )
            ->add(
                'startTimestamp',
                DateTimeType::class,
                [
                    'label' => 'label.startDate',
                    'input' => 'timestamp',
                    'constraints' => [
                        new PositiveOrZero()
                    ],
                    'empty_data' => '1970-01-01T00:00'
                ]
            )
            ->add(
                'endTimestamp',
                DateTimeType::class,
                [
                    'label' => 'label.endDate',
                    'input' => 'timestamp',
                    'constraints' => [
                        new PositiveOrZero()
                    ],
                    'empty_data' => '1970-01-01T00:00'
                ]
            )
            ->add(
                'market',
                CheckboxType::class,
                [
                    'label' => 'label.market',
                    'required' => false
                ]
            )
            ->add(
                'federation',
                CheckboxType::class,
                [
                    'label' => 'label.federation',
                    'required' => false
                ]
            )
            ->add(
                'federationLimit',
                IntegerType::class,
                [
                    'label' => 'label.federationLimit',
                    'constraints' => [
                        new Positive()
                    ],
                    'empty_data' => '0'
                ]
            )
            ->add(
                'resources',
                ResourcesType::class,
                [
                    'label' => 'label.startResources',
                ]
            )
            ->add(
                'submit',
                SubmitType::class,
                [
                    'label' => 'label.save'
                ]
            );
    }

    #[\Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(
            [
                'data_class' => World::class,
                'translation_domain' => 'world'
            ]
        );
    }
}
