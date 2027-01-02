<?php
/**
 * Writing guides for the AI (Ai\Guides): what good sample content is for each kind of product. English and not translated:
 * only the model reads them. Each goes out with its own product's texts on every request, so keep one under 130 words.
 * They guide the words only. Prices, dates, pay, hours and map pins are not text, and the AI never changes them.
 *
 * @package WbcomDemo
 */

defined( 'ABSPATH' ) || exit;

$wbcom_demo_community = 'Good community content sounds like many people, not one writer. Vary length and mood: a short win, a question that needs an answer, a tip with one concrete detail, a small complaint, a thank you. '
	. 'Most posts are about the site\'s subject, a few about everyday life around it. A reply answers what the post said and adds something; it does not praise it in general words. '
	. 'Space and group names are what members would call them, two or three words, each about a different part of the subject. Avoid posts that announce how great the community is.';

$wbcom_demo_courses = 'A course title says what the student can do afterwards, not only the topic. Lessons go in the order a teacher would take: first a small result, then the pieces it needs, then a project. '
	. 'Each lesson title is one task or one idea, and no lesson repeats another. Course text names who it is for and what to have ready. Quiz questions have one clearly right answer that the lesson taught, and wrong answers a beginner would really pick. '
	. 'A review names one thing that helped or one thing that was hard; not every review is glowing.';

$wbcom_demo_jobs = 'A job title is the one used in that trade, with the level when it matters, never a clever one. Cover different kinds of work in the field, not one role repeated. '
	. 'The description says what the person does in a normal week, who they work with and what they must already know, in plain sentences. Companies differ: size, age, what they sell. '
	. 'Each company\'s line says what it makes or does, so a visitor understands it without knowing the name. A job fits the company that posts it. No "rock star", "ninja" or "fast-paced environment".';

$wbcom_demo_places = 'A place name sounds like a real independent business and hints at what it is; the names do not share one pattern. The description gives what you get there, what it is known for and one practical detail, such as where to sit or when it is quiet. '
	. 'Keep the kind of place: a hotel stays a hotel, because its hours and fields stay. Areas and streets belong to the same city or region as the site. '
	. 'A review comes from one visit: what the person had or did, and how it went. Some are short, some mention a small drawback.';

$wbcom_demo_services = 'A service title says exactly what the buyer receives, in the seller\'s voice, starting as the original does. The description lists what is included, what the buyer must send first and what is not included. '
	. 'Packages grow in a way a buyer understands: more pieces, more rounds or faster, never vague words such as premium quality. Different sellers offer different work and write differently. '
	. 'A review tells what was ordered and how the seller handled it.';

$wbcom_demo_store = 'A product name is what the shop\'s label would say: the thing first, then the detail that sets it apart. The description says what it is made of or contains, who it suits and how it is used. '
	. 'Categories are what shoppers look for, not clever names. Every store sells a clear range, and its name and line fit that range. '
	. 'A review tells how the product did after some use, with one detail; not every review is perfect.';

return array(
	// The whole site: sent with every request.
	'understand'      => 'A part belongs in the list when the request names it in any words or language ("courseware" and '
		. '"training" are courses, "meetups" are events, "member directory" is members and groups) or could not work without '
		. 'it. Do not add parts only because they would be nice. A group of people is members and groups. Order: what the '
		. 'request is about comes first; what follows "with" or "and" comes after it. Mark the order clear only when one part '
		. 'plainly leads. A wish about money, mail, bookings or languages is not a part: put it in cannot.',
	'site'            => 'This is one site, and a visitor reads across all of it. Use one town or region everywhere when the site has one, and the trade\'s own everyday words. '
		. 'Names already given in the site\'s description and highlights are used exactly as written there. A person keeps the same work and interests everywhere. '
		. 'Prefer a concrete detail over an adjective. A page heading says what the visitor can do there. Do not write about the site being new, a demo or powered by anything. '
		. 'Nothing is offensive, and no health, money or legal promise is made.',

	'people'          => 'Twenty different people who would really join this site: beginners, regulars and a few experts, of different ages and jobs. A headline is what the person would type about themselves, not a job advert. A bio gives their work, why they are here and one small personal thing.',
	'pages'           => 'The About page says who the site is for, what people do here and how it is run, without praise. Questions are those a newcomer asks before joining, each answered in the first sentence. A blog post teaches one useful thing about the subject and its title says which.',

	'buddynext'       => $wbcom_demo_community,
	'buddypress'      => $wbcom_demo_community,
	'peepso'          => $wbcom_demo_community,
	'jetonomy'        => 'A forum topic is a question or a claim people can answer, with enough detail to help: what was tried, what happened. Titles are specific enough to find again in a search. Replies disagree sometimes, give a reason, and one of them solves the question. '
		. 'Forum names follow how this field divides its subjects. An idea asks for one change and says who it helps.',
	'roadmap'         => 'Each item is one change a member of this site would ask for, named by what the member gets. The description says what is missing today. Planned, in progress and done items are believable for a site of this size.',
	'mediaverse'      => 'A photo title or caption says what is in the picture and why the person shared it, as people write under their own photos. Albums are named after an occasion, a project or a place.',
	'mediashield'     => 'A video title says what the viewer learns or sees. The description names who it is for and what it covers, in one or two sentences.',
	'memberblog'      => 'A member\'s post is personal and about one thing they did, learned or changed their mind about. The title is a plain statement or a question.',
	'gamification'    => 'A thank-you names what the person did and how it helped.',

	'learnomy'        => $wbcom_demo_courses,
	'learndash'       => $wbcom_demo_courses,
	'lifterlms'       => $wbcom_demo_courses,
	'sensei'          => $wbcom_demo_courses,
	'tutorlms'        => $wbcom_demo_courses,

	'careerboard'     => $wbcom_demo_jobs,
	'jobmanager'      => $wbcom_demo_jobs,

	'listora'         => $wbcom_demo_places,
	'geodirectory'    => $wbcom_demo_places,

	'eventonomy'      => 'An event title says what happens, not only the theme. The description tells who should come, what they do there and what to bring, and it reads as written by the host. Mix small regular meetups with a few big ones, and in person with online where the original does. '
		. 'The venue suits the size and kind of event. Keep the time of day and the length that the original implies, because the dates stay.',

	'sellservices'    => $wbcom_demo_services,
	'woosellservices' => $wbcom_demo_services,

	'woocommerce'     => $wbcom_demo_store,
	'dokan'           => $wbcom_demo_store,
	'wcfm'            => $wbcom_demo_store,
	'wcvendors'       => $wbcom_demo_store,
);
