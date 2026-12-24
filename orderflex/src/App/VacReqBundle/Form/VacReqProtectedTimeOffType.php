<?php
/**
 * Copyright (c) 2017 Cornell University
 *
 *  Licensed under the Apache License, Version 2.0 (the "License");
 *  you may not use this file except in compliance with the License.
 *  You may obtain a copy of the License at
 *
 *  http://www.apache.org/licenses/LICENSE-2.0
 *
 *  Unless required by applicable law or agreed to in writing, software
 *  distributed under the License is distributed on an "AS IS" BASIS,
 *  WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 *  See the License for the specific language governing permissions and
 *  limitations under the License.
 */

namespace App\VacReqBundle\Form;

use App\UserdirectoryBundle\Entity\User; //process.py script: replaced namespace by ::class: added use line for classname=User
use App\UserdirectoryBundle\Entity\Institution; //process.py script: replaced namespace by ::class: added use line for classname=Institution
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Doctrine\ORM\EntityRepository;

//Protected Time Off (sick leave) request form: modeled on VacReqRequestFloatingType.
//'prototype_name' => '__periods__' must match the 'timeaway-periods'
//classname used by addNewObject/removeExistingObject (user-basetitles.js).
class VacReqProtectedTimeOffType extends AbstractType
{

    protected $params;

    public function formConstructor( $params )
    {
        $this->params = $params;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $this->formConstructor($options['form_custom_value']);

        //enable status radio only for admin
        $readOnly = true;
        if( $this->params['roleAdmin'] ) {
            $readOnly = false;
        }

        if( $this->params['cycle'] != 'new' ) {
            $builder->add('status', ChoiceType::class, array( //flipped
                'disabled' => $readOnly,
                'choices' => array(
                    'Pending' => 'pending',
                    'Approved' => 'approved',
                    'Rejected' => 'rejected',
                    'Canceled' => 'canceled'
                ),
                'label' => "Status:",
                'expanded' => true,
                'multiple' => false,
                'required' => true,
                'attr' => array('class' => 'horizontal_type_wide'),
            ));

            $builder->add('approverComment', TextareaType::class, array(
                'label' => "Approver Comment:",
                'required' => false,
                'disabled' => $readOnly,
                'attr' => array('class' => 'textarea form-control'),
            ));
        }

        if( $this->params['cycle'] == 'show' ) {
            //approver
            $builder->add('approver', EntityType::class, array(
                'class' => User::class,
                'label' => "Approver:",
                'required' => false,
                'attr' => array('class' => 'combobox combobox-width', 'readonly'=>true),
            ));
        }

        if( $this->params['cycle'] != 'show' ) {
            $builder->add('submitter', EntityType::class, array(
                'class' => User::class,
                'label' => "Request Submitter:",
                'required' => true,
                'multiple' => false,
                'attr' => array('class' => 'combobox combobox-width', 'readonly'=>true),
                'query_builder' => function (EntityRepository $er) {
                    return $er->createQueryBuilder('user')
                        ->leftJoin("user.infos","infos")
                        ->leftJoin("user.employmentStatus", "employmentStatus")
                        ->leftJoin("employmentStatus.employmentType", "employmentType")
                        ->andWhere("user.keytype IS NOT NULL AND user.primaryPublicUserId != 'system'")
                        ->andWhere("employmentType.name != 'Pathology Fellowship Applicant' OR employmentType.id IS NULL")
                        ->orderBy("infos.lastName","ASC");
                },
            ));

            $builder->add('user', EntityType::class, array(
                'class' => User::class,
                'label' => "Person Away:",
                'multiple' => false,
                'attr' => array('class' => 'combobox combobox-width'),
                'query_builder' => function (EntityRepository $er) {
                    return $er->createQueryBuilder('user')
                        ->leftJoin("user.infos","infos")
                        ->leftJoin("user.employmentStatus", "employmentStatus")
                        ->leftJoin("employmentStatus.employmentType", "employmentType")
                        ->andWhere("user.keytype IS NOT NULL AND user.primaryPublicUserId != 'system'")
                        ->andWhere("employmentType.name != 'Pathology Fellowship Applicant' OR employmentType.id IS NULL")
                        ->orderBy("infos.lastName","ASC");
                },
            ));
        }

        //organizationalInstitutions
        $requiredInst = false;
        if( count($this->params['organizationalInstitutions']) == 1 ) {
            $requiredInst = true;
        }

        $builder->add('institution', ChoiceType::class, array( //flipped
            'label' => "Organizational Group:",
            'required' => $requiredInst,
            'attr' => array('class' => 'combobox combobox-width vacreq-institution', 'placeholder' => 'Organizational Group'),
            'choices' => $this->params['organizationalInstitutions'],
        ));
        $builder->get('institution')
            ->addModelTransformer(new CallbackTransformer(
                //original from DB to form: institutionObject to institutionId
                    function($originalInstitution) {
                        if( is_object($originalInstitution) && $originalInstitution->getId() ) { //object
                            return $originalInstitution->getId();
                        }
                        return $originalInstitution; //id
                    },
                    //reverse from form to DB: institutionId to institutionObject
                    function($submittedInstitutionObject) {
                        if( $submittedInstitutionObject ) { //id
                            $institutionObject = $this->params['em']->getRepository(Institution::class)->find($submittedInstitutionObject);
                            return $institutionObject;
                        }
                        return null;
                    }
                )
            );

        //protected time off fields
        $builder->add('phone', null, array(
            'label' => "Phone Number for the person away:",
            'data' => "+1 123 456-7890",
            'attr' => array('class' => 'form-control vacreq-phone'),
        ));

        $builder->add('leaveType', ChoiceType::class, array(
            'label' => "Protected Leave Type:",
            'required' => true,
            'expanded' => true,
            'multiple' => false,
            'choices' => array(
                'Paid' => 'paid',
                'Unpaid' => 'unpaid'
            ),
            'attr' => array('class' => 'horizontal_type_wide'),
        ));

        $builder->add('comment', TextareaType::class, array(
            'label' => "Comment (optional):",
            'required' => false,
            'attr' => array('class' => 'textarea form-control', 'rows' => 3),
        ));

        $builder->add('periods', CollectionType::class, array(
            'entry_type' => VacReqProtectedPeriodType::class,
            'entry_options' => array('form_custom_value' => $this->params),
            'label' => false,
            'required' => false,
            'allow_add' => true,
            'allow_delete' => true,
            'by_reference' => false,
            'prototype' => true,
            'prototype_name' => '__periods__',
        ));

    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(array(
            'data_class' => 'App\VacReqBundle\Entity\VacReqProtectedTimeOff',
            'form_custom_value' => null,
        ));
    }

    public function getBlockPrefix(): string
    {
        return 'oleg_vacreqbundle_protectedtimeoff';
    }

}
