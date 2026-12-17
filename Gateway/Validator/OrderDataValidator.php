<?php

namespace Billink\Billink\Gateway\Validator;

use Billink\Billink\Gateway\Helper\Gateway as GatewayHelper;
use Billink\Billink\Gateway\Helper\SubjectReader;
use Billink\Billink\Gateway\Helper\Workflow as WorkflowHelper;
use Billink\Billink\Observer\DataAssignObserver;
use Exception;
use Magento\Payment\Gateway\Command\GatewayCommand;
use Magento\Payment\Gateway\Validator\AbstractValidator;
use Magento\Payment\Gateway\Validator\ResultInterface;
use Magento\Payment\Gateway\Validator\ResultInterfaceFactory;

use function array_key_exists;

class OrderDataValidator extends AbstractValidator
{
    public const INDEX_FLAG_VALIDATION = 'validation';

    public function __construct(
        ResultInterfaceFactory $resultFactory,
        private readonly GatewayCommand $checkCommand,
        private readonly GatewayCommand $orderCommand,
        private readonly SubjectReader $subjectReader,
        private readonly WorkflowHelper $workflowHelper,
    ) {
        parent::__construct($resultFactory);
    }

    /**
     * Performs domain-related validation for business object
     */
    public function validate(array $validationSubject): ResultInterface
    {
        $payment = $this->subjectReader->readPayment($validationSubject);
        $paymentAI = $this->subjectReader->readPaymentAdditionalInformation($validationSubject);

        $validateFlag = isset($paymentAI[DataAssignObserver::VALIDATE_ORDER_FLAG]) && (bool) $paymentAI[DataAssignObserver::VALIDATE_ORDER_FLAG];

        $result = true;
        $resultMsg = [];

        if (!$validateFlag) {
            return $this->createResult($result, $resultMsg);
        }

        try {
            foreach ($this->getValidators() as $validator) {
                if (!$validator($validationSubject)) {
                    $result = false;
                }
            }
        } catch (Exception $e) {
            $result = false;
            $resultMsg[] = $e->getMessage();
        }

        if (!$result) {
            $payment->unsAdditionalInformation(GatewayHelper::CHECKUUID);
        }

        return $this->createResult($result, $resultMsg);
    }

    protected function getValidators(): array
    {
        return [
            function ($validationSubject) {
                $paymentAI = $this->subjectReader->readPaymentAdditionalInformation($validationSubject);
                $workflowType = $this->subjectReader->readPaymentWorkflowType($validationSubject);

                if (
                    !$this->workflowHelper->getIsWithCheck($workflowType)
                    || array_key_exists(GatewayHelper::CHECKUUID, $paymentAI)
                ) {
                    return true;
                }

                $this->checkCommand->execute($validationSubject);

                $validationSubject[self::INDEX_FLAG_VALIDATION] = true;
                $this->orderCommand->execute($validationSubject);

                return true;
            }
        ];
    }
}
