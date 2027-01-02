import { describe, expect, it } from 'vitest';
import {
  canAssign,
  canCancelAssignment,
  canCreateReport,
  canEditReport,
  canReviewReport,
  canStartAssignment,
} from './permissions';

const user = (role, expertId) => ({ id: 1, role, ...(expertId ? { expert: { id: expertId } } : {}) });
const claim = (status) => ({ status });
const assignment = (status, expertId = 2) => ({ status, expert: { id: expertId } });
const report = (status, expertId = 2) => ({ status, expert: { id: expertId } });

describe('canAssign', () => {
  it('is reserved to handlers, on a claim awaiting expertise', () => {
    expect(canAssign(user('manager'), claim('awaiting_expertise'))).toBe(true);
    expect(canAssign(user('admin'), claim('awaiting_expertise'))).toBe(true);
    expect(canAssign(user('manager'), claim('under_analysis'))).toBe(false);
    expect(canAssign(user('supervisor'), claim('awaiting_expertise'))).toBe(false);
    expect(canAssign(user('expert', 2), claim('awaiting_expertise'))).toBe(false);
  });
});

describe('assignment actions', () => {
  it('lets handlers cancel only a planned assignment', () => {
    expect(canCancelAssignment(user('manager'), assignment('planned'))).toBe(true);
    expect(canCancelAssignment(user('manager'), assignment('in_progress'))).toBe(false);
    expect(canCancelAssignment(user('expert', 2), assignment('planned'))).toBe(false);
  });

  it('lets handlers and the assigned expert start a planned assignment, nobody else', () => {
    expect(canStartAssignment(user('manager'), assignment('planned'))).toBe(true);
    expect(canStartAssignment(user('expert', 2), assignment('planned', 2))).toBe(true);
    expect(canStartAssignment(user('expert', 3), assignment('planned', 2))).toBe(false);
    expect(canStartAssignment(user('supervisor'), assignment('planned'))).toBe(false);
    expect(canStartAssignment(user('manager'), assignment('in_progress'))).toBe(false);
  });
});

describe('canCreateReport', () => {
  const started = [assignment('in_progress', 2)];

  it('is open to the expert whose expertise is in progress', () => {
    expect(canCreateReport(user('expert', 2), claim('expertise_in_progress'), started, [])).toBe(true);
  });

  it.each([
    ['another expert', user('expert', 3), 'expertise_in_progress', started, []],
    ['a manager', user('manager'), 'expertise_in_progress', started, []],
    ['a claim that is not in progress', user('expert', 2), 'expertise_scheduled', started, []],
    ['an assignment that has not started', user('expert', 2), 'expertise_in_progress', [assignment('planned', 2)], []],
    ['an open report already existing', user('expert', 2), 'expertise_in_progress', started, [report('draft')]],
  ])('is refused for %s', (_label, current, status, assignments, reports) => {
    expect(canCreateReport(current, claim(status), assignments, reports)).toBe(false);
  });

  it('is open again once the previous report is validated', () => {
    expect(canCreateReport(user('expert', 2), claim('expertise_in_progress'), started, [report('validated')])).toBe(true);
  });
});

describe('canEditReport', () => {
  it('lets the owner edit a draft or a rejected report only', () => {
    expect(canEditReport(user('expert', 2), report('draft'))).toBe(true);
    expect(canEditReport(user('expert', 2), report('rejected'))).toBe(true);
    expect(canEditReport(user('expert', 2), report('submitted'))).toBe(false);
    expect(canEditReport(user('expert', 2), report('validated'))).toBe(false);
    expect(canEditReport(user('expert', 3), report('draft', 2))).toBe(false);
    expect(canEditReport(user('manager'), report('draft'))).toBe(false);
  });
});

describe('canReviewReport', () => {
  it('requires a handler, a submitted report and a claim awaiting validation', () => {
    expect(canReviewReport(user('manager'), claim('awaiting_validation'), report('submitted'))).toBe(true);
    expect(canReviewReport(user('manager'), claim('report_submitted'), report('submitted'))).toBe(false);
    expect(canReviewReport(user('manager'), claim('awaiting_validation'), report('draft'))).toBe(false);
    expect(canReviewReport(user('expert', 2), claim('awaiting_validation'), report('submitted'))).toBe(false);
    expect(canReviewReport(user('supervisor'), claim('awaiting_validation'), report('submitted'))).toBe(false);
  });
});