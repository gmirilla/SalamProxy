<?php

// GENERATED from the NAICOM Postman collection. Gateway endpoints only.
// ':param' segments match any single path segment.

return [
    ['GET', 'v1/broker/credit/search'], // GET Broker Credit Search
    ['GET', 'v1/broker/loss-adjuster/fee/search'], // GET Search Loss Adjuster Fees
    ['GET', 'v1/broker/loss-adjuster/receipts/search'], // GET Search Loss Adjuster Receipts
    ['GET', 'v1/claim/reinsurance/search'], // GET Reinsurance Claim Search
    ['GET', 'v1/claim/search'], // GET Claim Search
    ['GET', 'v1/client/search'], // GET searchClient
    ['GET', 'v1/finance/expenses/search'], // GET Finance Expenses Search
    ['GET', 'v1/onboarding/coinsurance/company/search'], // GET Search coinsurance companies
    ['GET', 'v1/onboarding/coinsurance/search'], // GET Search Coinsurance
    ['GET', 'v1/policy/benefit/search'], // GET searchPolicyBenefit
    ['GET', 'v1/policy/bond/search'], // GET searchPolicyBond
    ['GET', 'v1/policy/commission/search'], // GET Policy Commission Search
    ['GET', 'v1/policy/search'], // GET searchPolicy
    ['GET', 'v1/product/investment/asset-movement/search'], // GET Investment Asset Movement Search
    ['GET', 'v1/product/investment/asset/search'], // GET Investment Asset Search
    ['GET', 'v1/product/investment/income/search'], // GET Search Investment Income
    ['GET', 'v1/product/investment/limit/search'], // GET Investment Limit Search
    ['GET', 'v1/product/investment/search'], // GET Search Investment fund
    ['GET', 'v1/product/license/search'], // GET Product License Search
    ['POST', 'v1/batch/generate/:batchRequestType'], // POST Generate bulk upload request ID
    ['POST', 'v1/broker/credit'], // POST Create Broker Credit
    ['POST', 'v1/broker/loss-adjuster/fee'], // POST Create Loss Adjuster Fee
    ['POST', 'v1/broker/loss-adjuster/receipts'], // POST Create Loss Adjuster Receipt
    ['POST', 'v1/claim/bulk/:requestId'], // POST Bulk Claim Submission
    ['POST', 'v1/claim/bulk/reinsurance/:requestId'], // POST Bulk Reinsurance Claim Submission
    ['POST', 'v1/client'], // POST createClient
    ['POST', 'v1/client/check-exist'], // POST checkClientExist
    ['POST', 'v1/client/fraud'], // POST createClientFraud
    ['POST', 'v1/finance/expenses/bulk/:requestId'], // POST Bulk Expense Submission
    ['POST', 'v1/onboarding/coinsurance'], // POST Create Coinsurance Onboarding
    ['POST', 'v1/onboarding/coinsurance/company'], // POST Create Coinsurance Company
    ['POST', 'v1/policy/bulk/bond/:requestId'], // POST createBulkPolicyBond
    ['POST', 'v1/policy/bulk/group-motor'], // POST createGroupMotorPolicy
    ['POST', 'v1/product/investment'], // POST Create Investment fund
    ['POST', 'v1/product/investment/asset'], // POST Create Investment Asset
    ['POST', 'v1/product/investment/asset-movement'], // POST Create Investment Asset Movement
    ['POST', 'v1/product/investment/bulk/income/:requestId'], // POST Bulk Investment Income Submission
    ['POST', 'v1/product/investment/limit'], // POST Create Investment Limit
    ['POST', 'v2/policy/bulk/annuity'], // POST createPolicyAnnuity
    ['POST', 'v2/policy/bulk/aviation'], // POST createPolicyAviation
    ['POST', 'v2/policy/bulk/basic'], // POST createPolicyBasic
    ['POST', 'v2/policy/bulk/bond/:requestId'], // POST createBulkPolicyBond
    ['POST', 'v2/policy/bulk/building'], // POST createPolicyBuilding
    ['POST', 'v2/policy/bulk/commission'], // POST Bulk Commission Submission
    ['POST', 'v2/policy/bulk/general-accident'], // POST createBulkGeneralAccident
    ['POST', 'v2/policy/bulk/group-life'], // POST createBulkPolicyGroupList
    ['POST', 'v2/policy/bulk/marine-cargo'], // POST createPolicyMarineCargo
    ['POST', 'v2/policy/bulk/marine-hull'], // POST createPolicyMarineHull
    ['POST', 'v2/policy/bulk/motor/:requestId'], // POST createBulkPolicyMotor
    ['POST', 'v2/policy/bulk/receipt/:requestId'], // POST createBulkReceipt
    ['POST', 'v2/policy/bulk/reinsurance'], // POST createPolicyReinsurance
    ['PUT', 'v1/broker/loss-adjuster/fee/:id'], // PUT Update Loss Adjuster Fee
    ['PUT', 'v1/broker/loss-adjuster/receipts/:id'], // PUT Update Loss Adjuster Receipt
    ['PUT', 'v1/claim/reinsurance/:id'], // PUT Update Reinsurance Claim
    ['PUT', 'v1/claim/reserve'], // PUT Update claim reserve
    ['PUT', 'v1/claim/status'], // PUT Update claim status
    ['PUT', 'v1/client/:id'], // PUT updateClient
    ['PUT', 'v1/client/fraud/:id'], // PUT updateClientFraud
    ['PUT', 'v1/finance/expenses/:id'], // PUT Update Finance Expense
    ['PUT', 'v1/policy/commission/:id'], // PUT Update Policy Commission
    ['PUT', 'v1/product/investment/:id'], // PUT Update Investment
    ['PUT', 'v1/product/investment/asset-movement/:id'], // PUT Update Investment Asset Movement
    ['PUT', 'v1/product/investment/asset/:id'], // PUT Update Investment Asset
    ['PUT', 'v1/product/investment/income/:id'], // PUT Update Investment Income
    ['PUT', 'v1/product/investment/limit/:id'], // PUT Update Investment Limit
    ['PUT', 'v2/policy/cancel'], // PUT cancelPolicy
];
