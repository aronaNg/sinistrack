import { Stack } from '@mui/material';
import AssignmentsSection from '../../../expertise/components/AssignmentsSection';
import ReportsSection from '../../../expertise/components/ReportsSection';
import { useGetAssignmentsQuery, useGetReportsQuery } from '../../../expertise/expertiseApi';

const NONE = [];

export default function ExpertiseTab({ claim }) {
  const { data: assignments = NONE, isLoading: loadingAssignments, error: assignmentsError } = useGetAssignmentsQuery(claim.id);
  const { data: reports = NONE, isLoading: loadingReports, error: reportsError } = useGetReportsQuery(claim.id);

  return (
    <Stack spacing={4}>
      <AssignmentsSection claim={claim} assignments={assignments} loading={loadingAssignments} error={assignmentsError} />
      <ReportsSection
        claim={claim}
        assignments={assignments}
        reports={reports}
        loading={loadingReports}
        error={reportsError}
      />
    </Stack>
  );
}