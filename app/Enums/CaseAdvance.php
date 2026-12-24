<?php

namespace App\Enums;

/** Suggested task for a visible milestone, never a persisted status or authorization. */
enum CaseAdvance
{
    case SubmitRequest;
    case StartProposal;
    case IssueProposal;
    case SendProposal;
    case RecordDecision;
    case ReviseProposal;
    case OpenOrder;
    case ReleaseOrder;
    case StartExecution;
    case ContinueExecution;
    case Certificates;
    case Returns;
    case CheckClosure;
    case CloseOrder;
}
