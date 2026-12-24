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

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\TextType;

//One entry of the protected time off (sick leave) periods collection,
//bound to VacReqProtectedPeriod. CSS classes timeaway-* are used by
//timeAwayUpdateQuantity() JS in the request page template.
class VacReqProtectedPeriodType extends AbstractType
{
    protected $params;

    public function formConstructor( $params )
    {
        $this->params = $params;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $this->formConstructor($options['form_custom_value']);

        $builder->add('startDate', DateType::class, array(
            'label' => 'From (Date):',
            'widget' => 'single_text',
            'required' => false,
            'format' => 'MM/dd/yyyy',
            'html5' => false,
            'attr' => array('class' => 'datepicker form-control timeaway-from-date')
        ));

        $builder->add('startTime', TextType::class, array(
            'label' => 'From (Time):',
            'required' => false,
            'attr' => array('class' => 'form-control timeaway-from-time', 'placeholder' => 'HH:MM')
        ));

        $builder->add('endDate', DateType::class, array(
            'label' => 'To (Date):',
            'widget' => 'single_text',
            'required' => false,
            'format' => 'MM/dd/yyyy',
            'html5' => false,
            'attr' => array('class' => 'datepicker form-control timeaway-to-date')
        ));

        $builder->add('endTime', TextType::class, array(
            'label' => 'To (Time):',
            'required' => false,
            'attr' => array('class' => 'form-control timeaway-to-time', 'placeholder' => 'HH:MM')
        ));

        $builder->add('quantityHours', TextType::class, array(
            'label' => 'Quantity of hours:',
            'required' => false,
            'attr' => array('class' => 'form-control timeaway-quantity', 'readonly' => 'readonly')
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(array(
            'data_class' => 'App\VacReqBundle\Entity\VacReqProtectedPeriod',
            'form_custom_value' => null,
        ));
    }
}
