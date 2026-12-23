# Tool execution

`PropertyTools` registers server-owned names, descriptions, strict parameter shapes, risk, idempotency, timeout metadata and typed results. The registry advertises only tools belonging to the selected agent. The executor rechecks role, schema and business rules after the model response. The five-second timeout in tool metadata describes local operations. Remote requests use separate adapter and queue deadlines.

| Category | Tools and behavior |
| --- | --- |
| Read | `findCustomer`, `getCustomerDetails`, `getPropertyDetails`, `getCaseState`, `createCase` returns the existing scoped case, `findAvailableContractors`, `checkContractorAvailability`, `calculateEstimatedCost`, `searchKnowledgeBase` |
| Reversible write | `updateCase`, `addCaseNote`, `delegateTask`, `returnTask`, `waitForEvent`, `escalateCase`, `verifyTaskCompletion`, `closeCase` |
| Communication | `contactContractor`, `contactCustomer`, `sendSMS`, `sendEmail`, `initiatePhoneCall`, `transferCall`, `updateCRM`. Sandbox actions record effects locally. Twilio sending has a separate approval and delivery policy. |
| Commitment | `scheduleAppointment` and `rescheduleAppointment` require matching provider/customer slot evidence and approval. A tenant contractor lock and unique slot enforce conflict checks. |
| Sensitive review | `requestHumanApproval` parks the case for review. |

Cases are opened by a verified operator or trusted intake. Allowing the model to carry the active case forward via `createCase` avoids multiplying cases through an agent loop. Reads resolve tenant-scoped IDs and communication recipients from the current case. Arbitrary URLs, shell access, filesystem access, SQL and agent role administration are outside the registry.

A tool can deny a business precondition. The model receives the outcome and can choose another permitted action. Commitment approval binds the selected tool and its payload to a specific case version. A later event supersedes the approval.
