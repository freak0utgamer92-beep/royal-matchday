<?php
require_once __DIR__.'/TrainingModel.class.php';

/** Former individual training URLs open the corresponding area of the training center. */
class IndividualTrainingModel extends TrainingModel {
    public function getTemplateParameters() {
        $_GET['training_tab']='individual';
        $parameters=parent::getTemplateParameters();
        $parameters['tab']='individual';
        return $parameters;
    }
}
