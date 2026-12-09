import { beforeEach, describe, expect, it } from 'vitest';
import { resetTourState, useTour } from '../useTour';
import { totalTourSteps, tourSteps } from '../tour-steps';

describe('useTour', () => {
    beforeEach(() => {
        window.localStorage.clear();
        resetTourState();
    });

    it('exposes a complete, well-formed script', () => {
        expect(totalTourSteps).toBeGreaterThan(10);
        expect(new Set(tourSteps.map((step) => step.id)).size).toBe(totalTourSteps);

        for (const step of tourSteps) {
            expect(step.id).toBeTruthy();
            expect(step.title).toBeTruthy();
            expect(step.body.length).toBeGreaterThan(40);
        }
    });

    it('starts at the first step and advances through the script', () => {
        const tour = useTour();

        tour.start();

        expect(tour.state.open).toBe(true);
        expect(tour.state.index).toBe(0);
        expect(tour.current.value.id).toBe('welcome');

        tour.next();

        expect(tour.state.index).toBe(1);
        expect(tour.current.value.id).toBe('nav-connections');

        tour.prev();

        expect(tour.state.index).toBe(0);
    });

    it('clamps movement at both ends', () => {
        const tour = useTour();

        tour.start();
        tour.prev();

        expect(tour.state.index).toBe(0);

        for (let index = 0; index < totalTourSteps + 5; index += 1) {
            tour.next();
        }

        expect(tour.state.completed).toBe(true);
        expect(tour.state.open).toBe(false);
        expect(tour.state.index).toBe(0);
    });

    it('persists progress per user', () => {
        const tour = useTour();

        tour.setUser(7);
        tour.start();
        tour.next();
        tour.next();

        expect(tour.state.index).toBe(2);

        resetTourState();
        tour.setUser(7);

        expect(tour.state.index).toBe(2);
        expect(tour.state.open).toBe(false);

        resetTourState();
        tour.setUser(8);

        expect(tour.state.index).toBe(0);
    });

    it('does not auto-start after the tour was dismissed', () => {
        const tour = useTour();

        tour.setUser(1);

        expect(tour.shouldAutoStart()).toBe(true);

        tour.start();
        tour.dismiss();

        expect(tour.state.dismissed).toBe(true);
        expect(tour.shouldAutoStart()).toBe(false);

        resetTourState();
        tour.setUser(1);

        expect(tour.shouldAutoStart()).toBe(false);
    });

    it('does not auto-start twice in the same browser', () => {
        const tour = useTour();

        tour.setUser(1);
        tour.markAutoStarted();

        resetTourState();
        tour.setUser(1);

        expect(tour.shouldAutoStart()).toBe(false);
    });

    it('restarts from the beginning after completion', () => {
        const tour = useTour();

        tour.setUser(1);
        tour.start();
        tour.complete();

        expect(tour.state.completed).toBe(true);

        tour.restart();

        expect(tour.state.open).toBe(true);
        expect(tour.state.completed).toBe(false);
        expect(tour.state.index).toBe(0);
    });

    it('records the page each step was armed on', () => {
        const tour = useTour();

        window.history.pushState({}, '', '/connections');
        tour.setUser(1);
        tour.start();

        expect(tour.state.armedPath).toBe('/connections');

        window.history.pushState({}, '', '/connections/create');
        tour.next();

        expect(tour.state.armedPath).toBe('/connections/create');
    });
});
