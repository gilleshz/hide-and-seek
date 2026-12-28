package fr.gshz.hideandseek.domain.model

/** The eight directions of a random location photo; the wire value is the compass code. */
enum class Compass(val wireValue: String) {
    N("N"), NE("NE"), E("E"), SE("SE"), S("S"), SW("SW"), W("W"), NW("NW"),
    ;

    val degrees: Double get() = ordinal * DEGREES_PER_SECTOR

    companion object {
        private const val DEGREES_PER_SECTOR = 45.0

        fun fromWireValue(value: String): Compass? = entries.firstOrNull { it.wireValue == value }

        /** The sector a heading in degrees falls in. */
        fun nearest(degrees: Double): Compass =
            entries[Math.floorMod(Math.round(degrees / DEGREES_PER_SECTOR).toInt(), entries.size)]
    }
}

/** Where the hider must stand, relative to their own zone centre, and which way the camera faces. */
data class RandomTarget(val distanceMeters: Int, val bearing: Compass, val facing: Compass)
