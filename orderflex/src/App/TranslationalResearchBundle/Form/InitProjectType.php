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

namespace App\TranslationalResearchBundle\Form;

use App\TranslationalResearchBundle\Entity\Project;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Minimalistic form for "Investigator's Initial Project Inquiry" (specialty 'inquiry')
 * with only the fields shown on the CTP new-project-inquiry page:
 * 'WCM Investigator Project Inquiry' (inquiryType='wcm', requester-group=Internal)
 * 'External Collaboration Project Inquiry' (inquiryType='external', requester-group=External)
 */
class InitProjectType extends AbstractType
{
    private $params;

    public function buildForm(FormBuilderInterface $builder, array $options)
    {
        $this->params = $options['form_custom_value'];
        $disabled = $this->params['disabled'];
        $inquiryType = isset($this->params['inquiryType']) ? $this->params['inquiryType'] : 'wcm';
        $specialtyStr = isset($this->params['specialtyStr']) ? strtolower($this->params['specialtyStr']) : 'inquiry';
        //'CTP Project' (ctp), 'CTP Mini-Grant Application' (ctpminigrant), 'CTP Conference Project' (ctpconference)
        $isCtpSpecialty = in_array($specialtyStr,array('ctp','ctpminigrant','ctpconference'));

//        $builder->add('createDate', DateType::class, array(
//            'label' => "Date:",
//            'widget' => 'single_text',
//            'required' => true,
//            'disabled' => $disabled,
//            'attr' => array('class' => 'datepicker form-control')
//        ));

        if( $isCtpSpecialty ) {
            //CTP project request fields (shown on the CTP project-request page)

            $builder->add('title', TextType::class, array(
                'label' => "Project Title:",
                'required' => true,
                'disabled' => $disabled,
                'attr' => array('class' => 'form-control')
            ));

            $builder->add('ctpPiName', TextType::class, array(
                'label' => "Principal Investigator:",
                'required' => true,
                'disabled' => $disabled,
                'attr' => array('class' => 'form-control')
            ));

            $builder->add('ctpDepartment', TextType::class, array(
                'label' => "Department:",
                'required' => true,
                'disabled' => $disabled,
                'attr' => array('class' => 'form-control')
            ));

            $builder->add('ctpPhone', TextType::class, array(
                'label' => "Phone:",
                'required' => false,
                'disabled' => $disabled,
                'attr' => array('class' => 'form-control')
            ));

            $builder->add('ctpInstitution', TextType::class, array(
                'label' => "Institution:",
                'required' => true,
                'disabled' => $disabled,
                'attr' => array('class' => 'form-control')
            ));

            $builder->add('ctpContactName', TextType::class, array(
                'label' => "Contact Name:",
                'required' => true,
                'disabled' => $disabled,
                'attr' => array('class' => 'form-control')
            ));

            $builder->add('ctpContactEmail', EmailType::class, array(
                'label' => "Contact Email Address:",
                'required' => true,
                'disabled' => $disabled,
                'attr' => array('class' => 'form-control')
            ));

            $builder->add('description', TextareaType::class, array(
                'label' => "Background & Introduction:",
                'required' => true,
                'disabled' => $disabled,
                'attr' => array('class' => 'textarea form-control')
            ));

            if( $specialtyStr === 'ctpminigrant' ) {
                //CTP Mini-Grant Application specific fields

                $builder->add('hypothesis', TextareaType::class, array(
                    'label' => "Hypothesis & Goals:",
                    'required' => true,
                    'disabled' => $disabled,
                    'attr' => array('class' => 'textarea form-control')
                ));

                $builder->add('ctpInnovation', TextareaType::class, array(
                    'label' => "Innovation:",
                    'required' => true,
                    'disabled' => $disabled,
                    'attr' => array('class' => 'textarea form-control')
                ));

                $builder->add('ctpImpact', TextareaType::class, array(
                    'label' => "Clinical Relevance and Impact:",
                    'required' => true,
                    'disabled' => $disabled,
                    'attr' => array('class' => 'textarea form-control')
                ));

                $builder->add('ctpPreliminary', TextareaType::class, array(
                    'label' => "Work to Date & Preliminary Data:",
                    'required' => true,
                    'disabled' => $disabled,
                    'attr' => array('class' => 'textarea form-control')
                ));

                $builder->add('ctpPlanSummary', TextareaType::class, array(
                    'label' => "Experimental Plan - Biostatistics:",
                    'required' => true,
                    'disabled' => $disabled,
                    'attr' => array('class' => 'textarea form-control')
                ));

                $builder->add('ctpPitfall', TextareaType::class, array(
                    'label' => "Pitfalls & Alternatives:",
                    'required' => true,
                    'disabled' => $disabled,
                    'attr' => array('class' => 'textarea form-control')
                ));

                $builder->add('ctpTimeline', TextareaType::class, array(
                    'label' => "Timeline & Milestones:",
                    'required' => true,
                    'disabled' => $disabled,
                    'attr' => array('class' => 'textarea form-control')
                ));

                $builder->add('ctpScope', TextareaType::class, array(
                    'label' => "Scope and Future Plans:",
                    'required' => true,
                    'disabled' => $disabled,
                    'attr' => array('class' => 'textarea form-control')
                ));

                $builder->add('ctpPersonnel', TextareaType::class, array(
                    'label' => "Personnel:",
                    'required' => true,
                    'disabled' => $disabled,
                    'attr' => array('class' => 'textarea form-control')
                ));

                $builder->add('budgetSummary', TextareaType::class, array(
                    'label' => "Budget:",
                    'required' => true,
                    'disabled' => $disabled,
                    'attr' => array('class' => 'textarea form-control')
                ));

                $builder->add('ctpRegulatory', TextareaType::class, array(
                    'label' => "IRB and Regulatory Information:",
                    'required' => true,
                    'disabled' => $disabled,
                    'attr' => array('class' => 'textarea form-control')
                ));

                $builder->add('ctpReferences', TextareaType::class, array(
                    'label' => "References:",
                    'required' => true,
                    'disabled' => $disabled,
                    'attr' => array('class' => 'textarea form-control')
                ));
            } else {
                //'CTP Project' and 'CTP Conference Project' fields

                $builder->add('ctpPlanSummary', TextareaType::class, array(
                    'label' => "Experimental Plan Summary:",
                    'required' => true,
                    'disabled' => $disabled,
                    'attr' => array('class' => 'textarea form-control')
                ));

                $builder->add('ctpFundingSource', TextareaType::class, array(
                    'label' => "Funding Source:",
                    'required' => true,
                    'disabled' => $disabled,
                    'attr' => array('class' => 'textarea form-control')
                ));
            }
        } elseif( $inquiryType === 'external' ) {
            //External Collaboration Project Inquiry fields

            $builder->add('ctpContactName', TextType::class, array(
                'label' => "External Collaborator Contact Name:",
                'required' => true,
                'disabled' => $disabled,
                'attr' => array('class' => 'form-control')
            ));

            $builder->add('ctpContactEmail', EmailType::class, array(
                'label' => "External Contact Email:",
                'required' => true,
                'disabled' => $disabled,
                'attr' => array('class' => 'form-control')
            ));

            $builder->add('ctpInstitution', TextType::class, array(
                'label' => "Institution:",
                'required' => true,
                'disabled' => $disabled,
                'attr' => array('class' => 'form-control')
            ));

            $builder->add('ctpPhone', TextType::class, array(
                'label' => "Contact Phone Number (optional):",
                'required' => false,
                'disabled' => $disabled,
                'attr' => array('class' => 'form-control')
            ));
        } else {
            //WCM Investigator Project Inquiry fields

            $builder->add('title', TextType::class, array(
                'label' => "Project Title:",
                'required' => true,
                'disabled' => $disabled,
                'attr' => array('class' => 'form-control')
            ));

            $builder->add('ctpPiName', TextType::class, array(
                'label' => "Principal Investigator:",
                'required' => true,
                'disabled' => $disabled,
                'attr' => array('class' => 'form-control')
            ));

            $builder->add('ctpDepartment', TextType::class, array(
                'label' => "Department:",
                'required' => true,
                'disabled' => $disabled,
                'attr' => array('class' => 'form-control')
            ));

            $builder->add('ctpPhone', TextType::class, array(
                'label' => "Phone:",
                'required' => false,
                'disabled' => $disabled,
                'attr' => array('class' => 'form-control')
            ));

            $builder->add('ctpContactName', TextType::class, array(
                'label' => "Contact Name:",
                'required' => true,
                'disabled' => $disabled,
                'attr' => array('class' => 'form-control')
            ));

            $builder->add('ctpContactEmail', EmailType::class, array(
                'label' => "Contact Email Address:",
                'required' => true,
                'disabled' => $disabled,
                'attr' => array('class' => 'form-control')
            ));
        }

        //Common fields for both inquiry types
        if( !$isCtpSpecialty ) {
            $builder->add('description', TextareaType::class, array(
                'label' => "Background:",
                'required' => true,
                'disabled' => $disabled,
                'attr' => array('class' => 'textarea form-control')
            ));

            $builder->add('ctpPlanSummary', TextareaType::class, array(
                'label' => "Experimental Plan Summary:",
                'required' => true,
                'disabled' => $disabled,
                'attr' => array('class' => 'textarea form-control')
            ));

            if( $inquiryType !== 'external' ) {
                $builder->add('ctpFundingSource', TextareaType::class, array(
                    'label' => "Funding Source:",
                    'required' => false,
                    'disabled' => $disabled,
                    'attr' => array('class' => 'textarea form-control')
                ));
            }
        }

        if( $this->params['saveAsDraft'] === true ) {
            $builder->add('saveAsDraft', SubmitType::class, array(
                'label' => 'Save Draft Project Request',
                'attr' => array('class' => 'btn btn-warning')
            ));
        }
        if( $this->params['submitIrbReview'] === true ) {
            $builder->add('submitIrbReview', SubmitType::class, array(
                'label' => 'Submit for Review',
                'attr' => array('class' => 'btn btn-success')
            ));
        }
        if( $this->params['updateProject'] === true ) {
            $builder->add('updateProject', SubmitType::class, array(
                'label' => 'Save Changes',
                'attr' => array('class' => 'btn btn-warning')
            ));
        }
    }

    public function configureOptions(OptionsResolver $resolver)
    {
        $resolver->setDefaults(array(
            'data_class' => Project::class,
            'form_custom_value' => null,
        ));
    }

    public function getBlockPrefix(): string
    {
        return 'project';
    }
}
