package fr.gshz.hideandseek.feature.map

import fr.gshz.hideandseek.domain.model.Compass
import fr.gshz.hideandseek.domain.model.CustomRule
import fr.gshz.hideandseek.domain.model.GameSize
import fr.gshz.hideandseek.domain.model.PhotoTarget
import org.junit.jupiter.api.Assertions.assertEquals
import org.junit.jupiter.api.Test
import kotlin.math.cos
import kotlin.math.sin

class RandomTargetMathTest {

    @Test
    fun `destination point is the asked distance and bearing away`() {
        Compass.entries.forEach { direction ->
            val pin = destinationPoint(48.8566, 2.3522, 400.0, direction.degrees)

            assertEquals(400.0, haversineMeters(48.8566, 2.3522, pin.latitude, pin.longitude), 1.0)
            val bearing = bearingDegrees(48.8566, 2.3522, pin.latitude, pin.longitude)
            assertEquals(direction, Compass.nearest(bearing))
        }
    }

    @Test
    fun `nearest sector wraps around north`() {
        assertEquals(Compass.N, Compass.nearest(350.0))
        assertEquals(Compass.NW, Compass.nearest(-45.0))
        assertEquals(Compass.NE, Compass.nearest(23.0))
    }

    @Test
    fun `heading of a flat phone is where its top edge points`() {
        // Flat, top edge east: device x points south, y east, z up.
        val rotation = floatArrayOf(0f, 1f, 0f, -1f, 0f, 0f, 0f, 0f, 1f)

        assertEquals(90.0, headingDegrees(rotation), 0.01)
    }

    @Test
    fun `heading of an upright phone is where its back camera points`() {
        // Upright, camera west: device x points north, y up, z (screen normal) east.
        val rotation = floatArrayOf(0f, 0f, 1f, 1f, 0f, 0f, 0f, 1f, 0f)

        assertEquals(270.0, headingDegrees(rotation), 0.01)
    }

    @Test
    fun `tilting a phone facing east never changes its heading`() {
        for (tilt in 0..90 step 5) {
            val up = Math.toRadians(tilt.toDouble())
            val (c, s) = cos(up).toFloat() to sin(up).toFloat()
            // Device x south, y east and rising with the tilt, z up and leaning back west.
            val rotation = floatArrayOf(0f, c, -s, -1f, 0f, 0f, 0f, s, c)

            assertEquals(90.0, headingDegrees(rotation), 0.01, "tilt $tilt")
        }
    }

    @Test
    fun `heading follows the top of the screen whichever way the display is rotated`() {
        // Flat: the physical edge that is at the top of the screen points north in each case.
        val flatByQuarterTurns = listOf(
            floatArrayOf(1f, 0f, 0f, 0f, 1f, 0f, 0f, 0f, 1f),
            floatArrayOf(0f, -1f, 0f, 1f, 0f, 0f, 0f, 0f, 1f),
            floatArrayOf(-1f, 0f, 0f, 0f, -1f, 0f, 0f, 0f, 1f),
            floatArrayOf(0f, 1f, 0f, -1f, 0f, 0f, 0f, 0f, 1f),
        )

        flatByQuarterTurns.forEachIndexed { turns, rotation ->
            val heading = headingDegrees(rotation, turns)

            assertEquals(0.0, smoothedDegrees(0.0, heading, 1.0), 0.01, "turns $turns")
        }
    }

    @Test
    fun `smoothing goes the short way through north`() {
        assertEquals(360.0, smoothedDegrees(350.0, 10.0, 0.5), 0.01)
        assertEquals(0.0, smoothedDegrees(10.0, 350.0, 0.5), 0.01)
    }

    @Test
    fun `photo list follows the rules and the game size`() {
        val standard = PhotoTarget.listFor(GameSize.Small, emptySet())
        val expert = PhotoTarget.listFor(GameSize.Small, setOf(CustomRule.ExpertPhotos, CustomRule.RandomPhoto))

        assertEquals(6, standard.size)
        assertEquals(9, expert.size)
        assertEquals(PhotoTarget.RandomLocation, expert.last())
        assertEquals(18, PhotoTarget.listFor(GameSize.Large, setOf(CustomRule.ExpertPhotos)).size)
    }
}
